<?php

declare(strict_types=1);

namespace Modules\Metering\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Credits\Enums\CreditLotStatus;
use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\CreditLedgerService;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Enums\SettlementStatus;
use Modules\Metering\Enums\UsageEventStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\CreditReservationAllocation;
use Modules\Metering\Models\Settlement;
use Modules\Metering\Models\SettlementItem;
use Modules\Metering\Models\UsageEvent;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Services\OutboxService;
use Modules\Products\Models\Product;

/**
 * reservation 统一结算。
 *
 * 一个 reservation 汇总全部用量事件，只允许成功结算一次；
 * 实际积分超过冻结额度时转为待补充预扣，不扣款、不产生负余额。
 */
class SettlementService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly CreditLedgerService $ledger,
        private readonly OutboxService $outbox,
    ) {
    }

    public function settle(CreditReservation $reservation, bool $final): Settlement
    {
        if (! $final) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '提交结算时必须标记 final=true');
        }

        $result = DB::transaction(function () use ($reservation): Settlement|array {
            $locked = CreditReservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === ReservationStatus::SETTLED->value) {
                return Settlement::query()->where('reservation_id', $locked->ulid)->firstOrFail();
            }

            $status = ReservationStatus::tryFrom($locked->status);
            if ($status !== ReservationStatus::RESERVED && $status !== ReservationStatus::AWAITING_TOPUP) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '当前预扣状态不可结算');
            }

            $events = UsageEvent::query()
                ->where('reservation_id', $locked->ulid)
                ->where('status', '!=', UsageEventStatus::REJECTED->value)
                ->orderBy('event_seq')
                ->lockForUpdate()
                ->get();

            $trial = $this->pricing->trial($locked->product_id, $events);
            $actual = (int) $trial['actual_credits'];
            $totalReserved = (int) $locked->reserved_credits;

            if ($actual > $totalReserved) {
                $wallet = Wallet::query()->where('ulid', $locked->wallet_id)->first();

                $locked->forceFill([
                    'status' => ReservationStatus::AWAITING_TOPUP->value,
                    'request_snapshot' => $this->trialSnapshot($locked, $actual, $totalReserved),
                ])->save();

                return [
                    'error' => ApiErrorCode::RESERVATION_INSUFFICIENT,
                    'data' => [
                        'reservation_id' => $locked->ulid,
                        'reserved_credits' => $totalReserved,
                        'actual_credits' => $actual,
                        'required_additional_credits' => $actual - $totalReserved,
                        'available_balance' => $wallet?->availableBalance() ?? 0,
                    ],
                ];
            }

            return $this->applySettlement($locked, $events, $trial, $actual, $totalReserved);
        });

        if (is_array($result)) {
            throw ApiException::make($result['error'], null, $result['data']);
        }

        return $result;
    }

    public function findForProduct(Product $product, string $settlementUlid): Settlement
    {
        $settlement = Settlement::query()
            ->with('items')
            ->where('product_id', $product->ulid)
            ->where('ulid', $settlementUlid)
            ->first();

        if ($settlement === null) {
            throw ApiException::make(ApiErrorCode::SETTLEMENT_NOT_FOUND);
        }

        return $settlement;
    }

    /**
     * @param  Collection<int, UsageEvent>  $events
     * @param  array{items: list<array<string, mixed>>, actual_credits: int, model_cost_amount: string, currency: string}  $trial
     */
    private function applySettlement(
        CreditReservation $reserved,
        Collection $events,
        array $trial,
        int $actual,
        int $totalReserved,
    ): Settlement {
        $wallet = Wallet::query()->where('ulid', $reserved->wallet_id)->lockForUpdate()->firstOrFail();

        $allocations = CreditReservationAllocation::query()
            ->where('reservation_id', $reserved->ulid)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $released = $totalReserved - $actual;
        $now = now();

        $settlement = Settlement::query()->create([
            'settlement_no' => 'SET' . strtoupper(bin2hex(random_bytes(9))),
            'reservation_id' => $reserved->ulid,
            'wallet_id' => $wallet->ulid,
            'tenant_id' => $reserved->tenant_id,
            'product_id' => $reserved->product_id,
            'usage_event_count' => $events->count(),
            'total_reserved_credits' => $totalReserved,
            'actual_credits' => $actual,
            'released_credits' => $released,
            'model_cost_amount' => $trial['model_cost_amount'],
            'currency' => $trial['currency'],
            'calculation_snapshot' => [
                'reservation_no' => $reserved->reservation_no,
                'request_id' => $reserved->request_id,
                'usage_event_count' => $events->count(),
                'total_reserved_credits' => $totalReserved,
                'actual_credits' => $actual,
                'released_credits' => $released,
                'model_cost_amount' => $trial['model_cost_amount'],
                'currency' => $trial['currency'],
                'items' => array_map(
                    static fn (array $item): array => $item['snapshot'],
                    $trial['items'],
                ),
                'settled_at' => $now->toIso8601String(),
            ],
            'status' => SettlementStatus::SETTLED->value,
            'idempotency_key' => 'settle:' . $reserved->ulid,
            'settled_at' => $now,
            'created_at' => $now,
        ]);

        $eventsByUlid = $events->keyBy('ulid');

        foreach ($trial['items'] as $item) {
            /** @var UsageEvent|null $event */
            $event = $eventsByUlid->get($item['snapshot']['event_id']);
            if ($event === null) {
                continue;
            }

            SettlementItem::query()->create([
                'settlement_id' => $settlement->ulid,
                'usage_event_id' => $event->ulid,
                'model_id' => $item['model']->ulid,
                'model_pricing_version_id' => $item['price']->ulid,
                'credit_pricing_rule_id' => $item['rule']->ulid,
                'pricing_rule_version' => $item['rule']->version,
                'input_tokens' => $event->input_tokens,
                'output_tokens' => $event->output_tokens,
                'image_count' => $event->image_count,
                'video_seconds' => $event->video_seconds,
                'call_count' => $event->call_count,
                'model_cost_amount' => $item['cost'],
                'credit_amount' => $item['credits'],
                'currency' => $item['currency'],
                'calculation_snapshot' => $item['snapshot'],
                'created_at' => $now,
            ]);
        }

        $remainingActual = $actual;

        foreach ($allocations as $allocation) {
            $available = (int) $allocation->reserved_credits
                - (int) $allocation->consumed_credits
                - (int) $allocation->released_credits;

            if ($available <= 0) {
                continue;
            }

            $consume = min($available, $remainingActual);
            $release = $available - $consume;

            $lot = CreditLot::query()->where('ulid', $allocation->credit_lot_id)->lockForUpdate()->first();

            if ($consume > 0) {
                $remainingActual -= $consume;
                $allocation->consumed_credits += $consume;

                $wallet->total_balance -= $consume;
                $wallet->frozen_balance -= $consume;

                if ($lot !== null) {
                    $lot->frozen_credits = max(0, $lot->frozen_credits - $consume);
                    $lot->remaining_credits = max(0, $lot->remaining_credits - $consume);
                }

                $this->ledger->record($wallet, LedgerEntryType::CONSUME, -$consume, -$consume, [
                    'credit_lot_id' => $allocation->credit_lot_id,
                    'reservation_id' => $reserved->ulid,
                    'idempotency_key' => 'settle-consume:' . $settlement->ulid . ':' . $allocation->credit_lot_id,
                    'business_type' => 'SETTLEMENT',
                    'business_id' => $settlement->ulid,
                    'description' => '积分结算消费',
                    'metadata' => ['credits' => $consume],
                ]);
            }

            if ($release > 0) {
                $allocation->released_credits += $release;

                $wallet->frozen_balance -= $release;

                if ($lot !== null) {
                    $lot->frozen_credits = max(0, $lot->frozen_credits - $release);
                }

                $this->ledger->record($wallet, LedgerEntryType::RELEASE, 0, -$release, [
                    'credit_lot_id' => $allocation->credit_lot_id,
                    'reservation_id' => $reserved->ulid,
                    'idempotency_key' => 'settle-release:' . $settlement->ulid . ':' . $allocation->credit_lot_id,
                    'business_type' => 'SETTLEMENT',
                    'business_id' => $settlement->ulid,
                    'description' => '积分结算释放差额',
                    'metadata' => ['credits' => $release],
                ]);
            }

            if ($lot !== null) {
                if ($lot->remaining_credits <= 0 && $lot->frozen_credits <= 0) {
                    $lot->status = CreditLotStatus::DEPLETED->value;
                }
                $lot->save();
            }

            $allocation->save();
        }

        if ($remainingActual > 0) {
            throw ApiException::make(ApiErrorCode::INTERNAL_ERROR, '预扣分配额度不足以完成结算');
        }

        $wallet->forceFill([
            'version' => $wallet->version + 1,
        ])->save();

        foreach ($trial['items'] as $item) {
            /** @var UsageEvent|null $event */
            $event = $eventsByUlid->get($item['snapshot']['event_id']);
            if ($event !== null) {
                $event->forceFill([
                    'status' => UsageEventStatus::SETTLED->value,
                    'billable' => $item['billable'],
                ])->save();
            }
        }

        $reserved->forceFill([
            'status' => ReservationStatus::SETTLED->value,
            'settled_at' => $now,
            'request_snapshot' => $this->settledSnapshot($reserved, $actual, $totalReserved, $settlement),
        ])->save();

        $this->outbox->record(
            WebhookEventType::CREDIT_SETTLED->value,
            'settlement',
            $settlement->ulid,
            $reserved->product_id,
            $reserved->tenant_id,
            [
                'reservation_id' => $reserved->ulid,
                'settlement_id' => $settlement->ulid,
                'settlement_no' => $settlement->settlement_no,
                'request_id' => $reserved->request_id,
                'reserved_credits' => $totalReserved,
                'actual_credits' => $actual,
                'released_credits' => $released,
            ],
        );

        return $settlement->load('items');
    }

    /**
     * @return array<string, mixed>
     */
    private function trialSnapshot(CreditReservation $reservation, int $actual, int $totalReserved): array
    {
        $snapshot = $reservation->request_snapshot ?? [];
        $snapshot['last_settlement_trial'] = [
            'actual_credits' => $actual,
            'reserved_credits' => $totalReserved,
            'required_additional_credits' => max(0, $actual - $totalReserved),
            'calculated_at' => now()->toIso8601String(),
        ];

        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    private function settledSnapshot(
        CreditReservation $reservation,
        int $actual,
        int $totalReserved,
        Settlement $settlement,
    ): array {
        $snapshot = $reservation->request_snapshot ?? [];
        $snapshot['last_settlement'] = [
            'settlement_id' => $settlement->ulid,
            'settlement_no' => $settlement->settlement_no,
            'actual_credits' => $actual,
            'reserved_credits' => $totalReserved,
            'released_credits' => $totalReserved - $actual,
            'settled_at' => now()->toIso8601String(),
        ];

        return $snapshot;
    }
}
