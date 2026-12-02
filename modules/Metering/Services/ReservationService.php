<?php

declare(strict_types=1);

namespace Modules\Metering\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Modules\Credits\Enums\CreditLotStatus;
use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\CreditLedgerService;
use Modules\Credits\Services\WalletService;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\CreditReservationAllocation;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Services\OutboxService;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\LsaUser;
use Modules\Tenants\Models\Tenant;

/**
 * 积分预扣：冻结、查询、释放与超时标记。
 */
class ReservationService
{
    /** 预扣有效期（秒）。 */
    public const int TTL_SECONDS = 600;

    public function __construct(
        private readonly WalletService $wallets,
        private readonly CreditLedgerService $ledger,
        private readonly OutboxService $outbox,
    ) {
    }

    /**
     * 创建预扣。product + tenant + request_id 幂等。
     *
     * @param  array{request_id: string, estimated_credits: int, feature_code?: string|null, idempotency_key?: string|null, metadata?: array<string, mixed>|null}  $data
     */
    public function create(Tenant $tenant, Product $product, ?LsaUser $user, array $data): CreditReservation
    {
        $estimated = (int) $data['estimated_credits'];
        if ($estimated <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '预扣积分必须大于 0');
        }

        $requestId = (string) $data['request_id'];
        $featureCode = $data['feature_code'] ?? null;
        $userId = $user?->ulid;
        $key = (string) ($data['idempotency_key'] ?? ('request:' . $requestId));

        $existing = $this->findExisting($product, $tenant, $requestId, $key, $estimated, $featureCode, $userId);
        if ($existing !== null) {
            return $existing;
        }

        $wallet = $this->wallets->ensure($tenant, $product);
        $this->wallets->assertActive($wallet);

        return DB::transaction(function () use ($tenant, $product, $wallet, $requestId, $featureCode, $userId, $key, $estimated, $data): CreditReservation {
            $lockedWallet = Wallet::query()->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();
            $this->wallets->assertActive($lockedWallet);

            // 锁内再次检查，避免并发重复冻结。
            $existing = $this->findExisting($product, $tenant, $requestId, $key, $estimated, $featureCode, $userId);
            if ($existing !== null) {
                return $existing;
            }

            if ($lockedWallet->availableBalance() < $estimated) {
                throw ApiException::make(ApiErrorCode::INSUFFICIENT_CREDITS, null, [
                    'available_credits' => $lockedWallet->availableBalance(),
                    'required_credits' => $estimated,
                ]);
            }

            $now = now();
            $expiresAt = $now->copy()->addSeconds(self::TTL_SECONDS);

            $lots = CreditLot::query()
                ->where('wallet_id', $lockedWallet->ulid)
                ->where('status', CreditLotStatus::ACTIVE->value)
                ->where('effective_at', '<=', $now)
                // 不允许选择会在预扣有效期内过期的批次。
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', $expiresAt))
                ->whereRaw('remaining_credits - frozen_credits > 0')
                ->orderByRaw('expires_at IS NULL, expires_at ASC, id ASC')
                ->lockForUpdate()
                ->get();

            $remaining = $estimated;
            /** @var list<array{lot: CreditLot, credits: int}> $allocations */
            $allocations = [];

            foreach ($lots as $lot) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, $lot->availableCredits());
                if ($take <= 0) {
                    continue;
                }

                $lot->frozen_credits += $take;
                $allocations[] = ['lot' => $lot, 'credits' => $take];
                $remaining -= $take;
            }

            if ($remaining > 0) {
                throw ApiException::make(ApiErrorCode::INSUFFICIENT_CREDITS, null, [
                    'available_credits' => $lockedWallet->availableBalance(),
                    'required_credits' => $estimated,
                ]);
            }

            $reservation = CreditReservation::query()->create([
                'reservation_no' => 'RSV' . strtoupper(bin2hex(random_bytes(9))),
                'request_id' => $requestId,
                'tenant_id' => $tenant->ulid,
                'product_id' => $product->ulid,
                'user_id' => $userId,
                'wallet_id' => $lockedWallet->ulid,
                'feature_code' => $featureCode,
                'estimated_credits' => $estimated,
                'initial_reserved_credits' => $estimated,
                'topup_total_credits' => 0,
                'reserved_credits' => $estimated,
                'status' => ReservationStatus::RESERVED->value,
                'idempotency_key' => $key,
                'request_snapshot' => [
                    'estimated_credits' => $estimated,
                    'feature_code' => $featureCode,
                    'external_user_id' => $data['external_user_id'] ?? null,
                    'metadata' => $data['metadata'] ?? null,
                    'requested_at' => $now->toIso8601String(),
                ],
                'expires_at' => $expiresAt,
            ]);

            $lockedWallet->forceFill([
                'frozen_balance' => $lockedWallet->frozen_balance + $estimated,
                'version' => $lockedWallet->version + 1,
            ])->save();

            foreach ($allocations as $allocation) {
                $allocation['lot']->save();

                CreditReservationAllocation::query()->create([
                    'reservation_id' => $reservation->ulid,
                    'wallet_id' => $lockedWallet->ulid,
                    'credit_lot_id' => $allocation['lot']->ulid,
                    'reserved_credits' => $allocation['credits'],
                ]);

                $this->ledger->record($lockedWallet, LedgerEntryType::RESERVE, 0, $allocation['credits'], [
                    'credit_lot_id' => $allocation['lot']->ulid,
                    'reservation_id' => $reservation->ulid,
                    'idempotency_key' => 'reserve:' . $reservation->ulid . ':' . $allocation['lot']->ulid,
                    'business_type' => 'RESERVATION',
                    'business_id' => $reservation->ulid,
                    'description' => '积分预扣',
                    'metadata' => ['credits' => $allocation['credits']],
                ]);
            }

            return $reservation->load('allocations');
        });
    }

    public function findForProduct(Product $product, string $reservationUlid): CreditReservation
    {
        $reservation = CreditReservation::query()
            ->with('allocations')
            ->where('product_id', $product->ulid)
            ->where('ulid', $reservationUlid)
            ->first();

        if ($reservation === null) {
            throw ApiException::make(ApiErrorCode::RESERVATION_NOT_FOUND);
        }

        return $reservation;
    }

    /**
     * 释放预扣（取消同样走此方法），重复调用幂等。
     */
    public function release(CreditReservation $reservation): CreditReservation
    {
        return DB::transaction(function () use ($reservation): CreditReservation {
            $locked = CreditReservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === ReservationStatus::RELEASED->value) {
                return $locked->load('allocations');
            }

            $status = ReservationStatus::tryFrom($locked->status);
            if ($status === null || ! $status->isReleasable()) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '当前预扣状态不可释放');
            }

            $wallet = Wallet::query()->where('ulid', $locked->wallet_id)->lockForUpdate()->firstOrFail();
            $allocations = CreditReservationAllocation::query()
                ->where('reservation_id', $locked->ulid)
                ->lockForUpdate()
                ->get();

            $releasedTotal = 0;
            /** @var list<array{lot_id: string, credits: int, released_after: int}> $released */
            $released = [];

            foreach ($allocations as $allocation) {
                $releasable = $allocation->reserved_credits - $allocation->consumed_credits - $allocation->released_credits;
                if ($releasable <= 0) {
                    continue;
                }

                $lot = CreditLot::query()->where('ulid', $allocation->credit_lot_id)->lockForUpdate()->first();
                if ($lot !== null) {
                    $lot->frozen_credits = max(0, $lot->frozen_credits - $releasable);
                    $lot->save();
                }

                $allocation->released_credits += $releasable;
                $allocation->save();

                $releasedTotal += $releasable;
                $released[] = [
                    'lot_id' => $allocation->credit_lot_id,
                    'credits' => $releasable,
                    'released_after' => $allocation->released_credits,
                ];
            }

            $wallet->forceFill([
                'frozen_balance' => max(0, $wallet->frozen_balance - $releasedTotal),
                'version' => $wallet->version + 1,
            ])->save();

            foreach ($released as $item) {
                $this->ledger->record($wallet, LedgerEntryType::RELEASE, 0, -$item['credits'], [
                    'credit_lot_id' => $item['lot_id'],
                    'reservation_id' => $locked->ulid,
                    'idempotency_key' => 'release:' . $locked->ulid . ':' . $item['lot_id'] . ':' . $item['released_after'],
                    'business_type' => 'RESERVATION',
                    'business_id' => $locked->ulid,
                    'description' => '积分预扣释放',
                    'metadata' => ['credits' => $item['credits']],
                ]);
            }

            $locked->forceFill([
                'status' => ReservationStatus::RELEASED->value,
                'released_at' => now(),
            ])->save();

            return $locked->load('allocations');
        });
    }

    /**
     * 超时扫描：仅标记待人工核查，不自动释放可能已发生调用的冻结积分。
     */
    public function markOverdueForReview(): int
    {
        return DB::transaction(function (): int {
            $reservations = CreditReservation::query()
                ->where('status', ReservationStatus::RESERVED->value)
                ->where('expires_at', '<=', now())
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                return 0;
            }

            $count = CreditReservation::query()
                ->whereIn('ulid', $reservations->pluck('ulid')->all())
                ->update([
                    'status' => ReservationStatus::REVIEW_REQUIRED->value,
                    'updated_at' => now(),
                ]);

            foreach ($reservations as $reservation) {
                $this->outbox->record(
                    WebhookEventType::CREDIT_RESERVATION_EXPIRED->value,
                    'credit_reservation',
                    $reservation->ulid,
                    $reservation->product_id,
                    $reservation->tenant_id,
                    [
                        'reservation_id' => $reservation->ulid,
                        'reservation_no' => $reservation->reservation_no,
                        'request_id' => $reservation->request_id,
                        'reserved_credits' => (int) $reservation->reserved_credits,
                        'expires_at' => $reservation->expires_at?->toIso8601String(),
                    ],
                );
            }

            return $count;
        });
    }

    private function findExisting(
        Product $product,
        Tenant $tenant,
        string $requestId,
        string $key,
        int $estimated,
        ?string $featureCode,
        ?string $userId,
    ): ?CreditReservation {
        $byRequest = CreditReservation::query()
            ->with('allocations')
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenant->ulid)
            ->where('request_id', $requestId)
            ->first();

        if ($byRequest !== null) {
            if ((int) $byRequest->estimated_credits !== $estimated
                || $byRequest->feature_code !== $featureCode
                || $byRequest->user_id !== $userId) {
                throw ApiException::make(ApiErrorCode::IDEMPOTENCY_CONFLICT);
            }

            return $byRequest;
        }

        $byKey = CreditReservation::query()
            ->with('allocations')
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenant->ulid)
            ->where('idempotency_key', $key)
            ->first();

        if ($byKey !== null && $byKey->request_id !== $requestId) {
            throw ApiException::make(ApiErrorCode::IDEMPOTENCY_CONFLICT);
        }

        return $byKey;
    }
}
