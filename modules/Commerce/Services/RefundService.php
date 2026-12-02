<?php

declare(strict_types=1);

namespace Modules\Commerce\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Services\SubscriptionService;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Enums\OrderType;
use Modules\Commerce\Enums\PaymentStatus;
use Modules\Commerce\Enums\RefundStatus;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\PaymentTransaction;
use Modules\Commerce\Models\Refund;
use Modules\Credits\Enums\CreditLotStatus;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\CreditLedgerService;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Services\OutboxService;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 退款：新增退款记录并按原批次反向记账，不修改历史流水。
 *
 * 支付退款与积分退回分别处理：充值订单按退款比例回收仍可用积分，
 * 套餐订单取消订阅，不做积分回收。
 */
class RefundService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly CreditLedgerService $ledger,
        private readonly SubscriptionService $subscriptions,
        private readonly OutboxService $outbox,
    ) {
    }

    public function refund(
        Order $order,
        int $amountMinor,
        ?string $reason = null,
        ?string $idempotencyKey = null,
        ?string $operatorType = null,
        ?string $operatorId = null,
    ): Refund {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = Refund::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if ($existing->order_id !== $order->ulid || $existing->amount_minor !== $amountMinor) {
                    throw ApiException::make(ApiErrorCode::IDEMPOTENCY_CONFLICT);
                }

                return $existing;
            }
        }

        if ($amountMinor <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '退款金额必须大于 0');
        }

        if (! $order->isRefundable()) {
            throw ApiException::make(ApiErrorCode::REFUND_NOT_ALLOWED);
        }

        $payment = $order->succeededPayment();
        if ($payment === null) {
            throw ApiException::make(ApiErrorCode::REFUND_NOT_ALLOWED, '订单没有成功的支付交易');
        }

        if ($amountMinor > $order->refundableAmountMinor()) {
            throw ApiException::make(ApiErrorCode::REFUND_NOT_ALLOWED, '退款金额超过可退金额');
        }

        $order->loadMissing('items');

        $reversal = OrderType::tryFrom($order->order_type) === OrderType::RECHARGE
            ? $this->planCreditReversal($order, $amountMinor)
            : ['credits' => 0, 'lots' => []];

        $refund = Refund::query()->create([
            'refund_no' => 'REF' . strtoupper(bin2hex(random_bytes(9))),
            'order_id' => $order->ulid,
            'payment_transaction_id' => $payment->ulid,
            'amount_minor' => $amountMinor,
            'reason' => $reason,
            'status' => RefundStatus::PENDING->value,
            'credit_reversed' => 0,
            'operator_type' => $operatorType,
            'operator_id' => $operatorId,
            'idempotency_key' => $idempotencyKey === '' ? null : $idempotencyKey,
            'metadata' => [
                'planned_credit_reversal' => $reversal['credits'],
            ],
        ]);

        try {
            $providerRefundId = $this->gateways->driver($payment->provider)->refund($payment, $refund->refund_no, $amountMinor);
        } catch (\Throwable $e) {
            $refund->forceFill(['status' => RefundStatus::FAILED->value])->save();
            throw $e;
        }

        return DB::transaction(function () use ($order, $refund, $payment, $reversal, $providerRefundId): Refund {
            $lockedRefund = Refund::query()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedRefund->status === RefundStatus::SUCCEEDED->value) {
                return $lockedRefund;
            }

            $reversed = 0;

            if ($reversal['credits'] > 0 && $reversal['lots'] !== []) {
                $reversed = $this->reverseCredits($lockedRefund, $lockedOrder, $reversal);
            } elseif (OrderType::tryFrom($lockedOrder->order_type) !== OrderType::RECHARGE) {
                $this->cancelSubscription($lockedOrder);
            }

            $lockedRefund->forceFill([
                'status' => RefundStatus::SUCCEEDED->value,
                'provider_refund_id' => $providerRefundId,
                'credit_reversed' => $reversed,
                'refunded_at' => now(),
            ])->save();

            $refundedTotal = (int) Refund::query()
                ->where('order_id', $lockedOrder->ulid)
                ->where('status', RefundStatus::SUCCEEDED->value)
                ->sum('amount_minor');

            $lockedOrder->forceFill([
                'status' => $refundedTotal >= $lockedOrder->payable_amount_minor
                    ? OrderStatus::REFUNDED->value
                    : OrderStatus::PARTIALLY_REFUNDED->value,
            ])->save();

            $lockedPayment = PaymentTransaction::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment->forceFill([
                'status' => $refundedTotal >= $lockedPayment->amount_minor
                    ? PaymentStatus::REFUNDED->value
                    : PaymentStatus::PARTIALLY_REFUNDED->value,
            ])->save();

            $this->outbox->record(
                WebhookEventType::ORDER_REFUNDED->value,
                'order',
                $lockedOrder->ulid,
                $lockedOrder->product_id,
                $lockedOrder->tenant_id,
                [
                    'order_id' => $lockedOrder->ulid,
                    'order_no' => $lockedOrder->order_no,
                    'refund_id' => $lockedRefund->ulid,
                    'refund_no' => $lockedRefund->refund_no,
                    'amount_minor' => (int) $lockedRefund->amount_minor,
                    'credit_reversed' => $reversed,
                    'order_status' => $lockedOrder->status,
                ],
            );

            return $lockedRefund;
        });
    }

    /**
     * 计算本次退款应回收的积分与可用批次。
     *
     * @return array{credits: int, lots: list<array{lot: CreditLot, available: int}>}
     */
    private function planCreditReversal(Order $order, int $amountMinor): array
    {
        $totalCredits = 0;
        foreach ($order->items as $item) {
            $totalCredits += (int) ($item->snapshot['credits'] ?? 0) * $item->quantity;
        }

        $credits = $order->payable_amount_minor > 0
            ? intdiv($totalCredits * $amountMinor, $order->payable_amount_minor)
            : 0;

        if ($credits <= 0) {
            return ['credits' => 0, 'lots' => []];
        }

        $itemIds = $order->items->pluck('ulid')->all();

        $lots = CreditLot::query()
            ->where('source_type', CreditSourceType::RECHARGE->value)
            ->where('source_ref_type', 'ORDER_ITEM')
            ->whereIn('source_ref_id', $itemIds)
            ->orderByRaw('expires_at IS NULL, expires_at ASC, id ASC')
            ->get();

        $available = 0;
        $rows = [];
        foreach ($lots as $lot) {
            $lotAvailable = max(0, (int) $lot->remaining_credits - (int) $lot->frozen_credits);
            if ($lotAvailable <= 0) {
                continue;
            }

            $rows[] = ['lot' => $lot, 'available' => $lotAvailable];
            $available += $lotAvailable;
        }

        if ($available < $credits) {
            throw ApiException::make(ApiErrorCode::REFUND_NOT_ALLOWED, '充值积分已被使用，剩余可退积分不足');
        }

        return ['credits' => $credits, 'lots' => $rows];
    }

    /**
     * @param  array{credits: int, lots: list<array{lot: CreditLot, available: int}>}  $reversal
     */
    private function reverseCredits(Refund $refund, Order $order, array $reversal): int
    {
        $walletIds = array_values(array_unique(array_map(
            static fn (array $row): string => (string) $row['lot']->wallet_id,
            $reversal['lots'],
        )));

        $wallets = Wallet::query()->whereIn('ulid', $walletIds)->lockForUpdate()->get()->keyBy('ulid');

        $remaining = $reversal['credits'];
        $reversed = 0;

        foreach ($reversal['lots'] as $row) {
            if ($remaining <= 0) {
                break;
            }

            /** @var CreditLot $lot */
            $lot = CreditLot::query()->whereKey($row['lot']->getKey())->lockForUpdate()->firstOrFail();
            $wallet = $wallets->get($lot->wallet_id);

            if ($wallet === null) {
                continue;
            }

            $available = max(0, (int) $lot->remaining_credits - (int) $lot->frozen_credits);
            $take = min($remaining, $available);
            if ($take <= 0) {
                continue;
            }

            $lot->remaining_credits -= $take;
            if ($lot->remaining_credits <= 0 && $lot->frozen_credits <= 0) {
                $lot->status = CreditLotStatus::DEPLETED->value;
            }
            $lot->save();

            $wallet->total_balance -= $take;
            $wallet->version += 1;
            $wallet->save();

            $this->ledger->record($wallet, LedgerEntryType::REVERSAL, -$take, 0, [
                'credit_lot_id' => $lot->ulid,
                'business_type' => 'REFUND',
                'business_id' => $refund->ulid,
                'idempotency_key' => 'refund:' . $refund->ulid . ':' . $lot->ulid,
                'description' => '退款回收充值积分',
                'metadata' => [
                    'refund_no' => $refund->refund_no,
                    'order_id' => $order->ulid,
                    'order_no' => $order->order_no,
                    'credits' => $take,
                ],
            ]);

            $remaining -= $take;
            $reversed += $take;
        }

        if ($remaining > 0) {
            throw ApiException::make(ApiErrorCode::REFUND_NOT_ALLOWED, '充值积分已被使用，剩余可退积分不足');
        }

        return $reversed;
    }

    private function cancelSubscription(Order $order): void
    {
        $tenant = Tenant::query()->where('ulid', $order->tenant_id)->first();
        $product = Product::query()->where('ulid', $order->product_id)->first();

        if ($tenant === null || $product === null) {
            return;
        }

        $subscription = $this->subscriptions->usableFor($product, $tenant);
        if ($subscription !== null) {
            $this->subscriptions->cancel($subscription);
        }
    }
}
