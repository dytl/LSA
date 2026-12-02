<?php

declare(strict_types=1);

namespace Modules\Metering\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Enums\UsageEventStatus;
use Modules\Metering\Enums\UsageStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\Settlement;
use Modules\Metering\Models\UsageEvent;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\LsaUser;
use Modules\Tenants\Models\Tenant;

/**
 * 用量事件接收与查询。
 *
 * 一个 reservation 可包含多条 usage event；事件在最终结算后锁定。
 */
class UsageEventService
{
    public function __construct(private readonly PricingService $pricing)
    {
    }

    /**
     * 接收单条用量事件，按 reservation + event_seq 幂等。
     *
     * @param  array<string, mixed>  $data
     * @return array{event: UsageEvent, created: bool}
     */
    public function report(Product $product, Tenant $tenant, ?LsaUser $user, array $data): array
    {
        $reservation = CreditReservation::query()
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenant->ulid)
            ->where('ulid', (string) $data['reservation_id'])
            ->first();

        if ($reservation === null) {
            throw ApiException::make(ApiErrorCode::RESERVATION_NOT_FOUND);
        }

        if ($reservation->request_id !== (string) $data['request_id']) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, 'request_id 与预扣记录不一致');
        }

        $this->assertReportable($reservation);

        $model = $this->pricing->resolveModel((string) $data['model_code']);
        $model->loadMissing('provider');

        $usage = $this->normalizeUsage(is_array($data['usage'] ?? null) ? $data['usage'] : []);
        $occurredAt = isset($data['occurred_at']) && $data['occurred_at'] !== null
            ? Carbon::parse((string) $data['occurred_at'])
            // 未传发生时间时使用预扣创建时间，保证重复上报的幂等摘要稳定。
            : ($reservation->created_at ?? now());
        $externalEventId = isset($data['provider_request_id']) && $data['provider_request_id'] !== null
            ? (string) $data['provider_request_id']
            : null;
        $eventSeq = (int) $data['event_seq'];
        $usageStatus = (string) ($data['usage_status'] ?? UsageStatus::SUCCEEDED->value);

        $payloadHash = $this->hashPayload([
            'request_id' => (string) $data['request_id'],
            'event_seq' => $eventSeq,
            'feature_code' => $data['feature_code'] ?? null,
            'reservation_id' => $reservation->ulid,
            'model_code' => (string) $data['model_code'],
            'usage_status' => $usageStatus,
            'usage' => $usage,
            'provider_request_id' => $externalEventId,
            'occurred_at' => $occurredAt->toIso8601String(),
            'metadata' => $data['metadata'] ?? null,
        ]);

        return DB::transaction(function () use (
            $reservation,
            $product,
            $tenant,
            $user,
            $data,
            $model,
            $usage,
            $occurredAt,
            $externalEventId,
            $eventSeq,
            $usageStatus,
            $payloadHash
        ): array {
            $locked = CreditReservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();
            $this->assertReportable($locked);

            $existing = UsageEvent::query()
                ->where('reservation_id', $locked->ulid)
                ->where('event_seq', $eventSeq)
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw ApiException::make(ApiErrorCode::USAGE_EVENT_DUPLICATE);
                }

                return ['event' => $existing, 'created' => false];
            }

            if ($externalEventId !== null) {
                $existingExternal = UsageEvent::query()
                    ->where('product_id', $product->ulid)
                    ->where('tenant_id', $tenant->ulid)
                    ->where('external_event_id', $externalEventId)
                    ->first();

                if ($existingExternal !== null) {
                    if (! hash_equals($existingExternal->payload_hash, $payloadHash)) {
                        throw ApiException::make(ApiErrorCode::USAGE_EVENT_DUPLICATE);
                    }

                    return ['event' => $existingExternal, 'created' => false];
                }
            }

            $event = UsageEvent::query()->create([
                'event_no' => 'USE' . strtoupper(bin2hex(random_bytes(9))),
                'external_event_id' => $externalEventId,
                'reservation_id' => $locked->ulid,
                'event_seq' => $eventSeq,
                'tenant_id' => $tenant->ulid,
                'product_id' => $product->ulid,
                'user_id' => $user?->ulid,
                'feature_code' => $data['feature_code'] ?? $locked->feature_code,
                'provider_code_snapshot' => $model->provider?->provider_code,
                'model_id' => $model->ulid,
                'model_code_snapshot' => $model->model_code,
                'billing_unit' => $model->billing_unit,
                'input_tokens' => $usage['input_tokens'],
                'output_tokens' => $usage['output_tokens'],
                'image_count' => $usage['image_count'],
                'video_seconds' => $usage['video_seconds'],
                'audio_seconds' => $usage['audio_seconds'],
                'call_count' => $usage['call_count'],
                'usage_status' => $usageStatus,
                'billable' => true,
                'raw_usage' => [
                    'usage' => $usage,
                    'provider_request_id' => $externalEventId,
                    'metadata' => $data['metadata'] ?? null,
                ],
                'payload_hash' => $payloadHash,
                'occurred_at' => $occurredAt,
                'reported_at' => now(),
                'status' => UsageEventStatus::RECEIVED->value,
                'created_at' => now(),
            ]);

            return ['event' => $event, 'created' => true];
        });
    }

    /**
     * 查询一个业务请求下的全部用量事件。
     *
     * @return array{reservation: CreditReservation, events: \Illuminate\Support\Collection<int, UsageEvent>, settlement: Settlement|null}
     */
    public function listForRequest(Product $product, Tenant $tenant, string $requestId): array
    {
        $reservation = CreditReservation::query()
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenant->ulid)
            ->where('request_id', $requestId)
            ->first();

        if ($reservation === null) {
            throw ApiException::make(ApiErrorCode::RESERVATION_NOT_FOUND);
        }

        $events = UsageEvent::query()
            ->where('reservation_id', $reservation->ulid)
            ->orderBy('event_seq')
            ->get();

        $settlement = Settlement::query()
            ->where('reservation_id', $reservation->ulid)
            ->first();

        return ['reservation' => $reservation, 'events' => $events, 'settlement' => $settlement];
    }

    private function assertReportable(CreditReservation $reservation): void
    {
        $status = ReservationStatus::tryFrom($reservation->status);

        if ($status === ReservationStatus::SETTLED) {
            throw ApiException::make(ApiErrorCode::RESERVATION_ALREADY_SETTLED);
        }

        if ($status !== ReservationStatus::RESERVED && $status !== ReservationStatus::AWAITING_TOPUP) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '当前预扣状态不可上报用量');
        }
    }

    /**
     * @param  array<string, mixed>  $usage
     * @return array{input_tokens: int, output_tokens: int, image_count: int, video_seconds: string, audio_seconds: string, call_count: int}
     */
    private function normalizeUsage(array $usage): array
    {
        return [
            'input_tokens' => max(0, (int) ($usage['input_tokens'] ?? 0)),
            'output_tokens' => max(0, (int) ($usage['output_tokens'] ?? 0)),
            'image_count' => max(0, (int) ($usage['image_count'] ?? 0)),
            'video_seconds' => $this->normalizeSeconds($usage['video_seconds'] ?? 0),
            'audio_seconds' => $this->normalizeSeconds($usage['audio_seconds'] ?? 0),
            'call_count' => max(0, (int) ($usage['call_count'] ?? 0)),
        ];
    }

    private function normalizeSeconds(mixed $value): string
    {
        $seconds = bcadd((string) $value, '0', 4);

        return bccomp($seconds, '0', 4) < 0 ? '0.0000' : $seconds;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hashPayload(array $payload): string
    {
        $canonical = $this->canonicalize($payload);

        return hash('sha256', (string) json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }
}
