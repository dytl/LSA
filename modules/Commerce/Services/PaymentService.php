<?php

declare(strict_types=1);

namespace Modules\Commerce\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Plan;
use Modules\Billing\Models\PlanPrice;
use Modules\Billing\Services\SubscriptionService;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Enums\OrderType;
use Modules\Commerce\Enums\PaymentStatus;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\PaymentTransaction;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Services\CreditService;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Services\OutboxService;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 支付发起、回调验签与支付成功后的履约。
 *
 * 支付回调以 payment_no + provider_transaction_id + 支付状态保证幂等，
 * 金额和币种必须与订单完全一致。
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly SubscriptionService $subscriptions,
        private readonly CreditService $credits,
        private readonly OutboxService $outbox,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function initiate(Order $order): array
    {
        if ($order->status !== OrderStatus::PENDING_PAYMENT->value) {
            throw ApiException::make(ApiErrorCode::ORDER_NOT_PAYABLE);
        }

        if ($order->expires_at !== null && $order->expires_at->isPast()) {
            $order->forceFill(['status' => OrderStatus::EXPIRED->value])->save();

            throw ApiException::make(ApiErrorCode::ORDER_NOT_PAYABLE, '订单已超过支付截止时间');
        }

        return DB::transaction(function () use ($order): array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::PENDING_PAYMENT->value) {
                throw ApiException::make(ApiErrorCode::ORDER_NOT_PAYABLE);
            }

            $gateway = $this->gateways->driver();

            $payment = PaymentTransaction::query()
                ->where('order_id', $locked->ulid)
                ->where('status', PaymentStatus::PENDING->value)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                $payment = PaymentTransaction::query()->create([
                    'order_id' => $locked->ulid,
                    'payment_no' => 'PAY' . strtoupper(bin2hex(random_bytes(9))),
                    'provider' => $gateway->provider(),
                    'amount_minor' => $locked->payable_amount_minor,
                    'currency' => $locked->currency,
                    'status' => PaymentStatus::PENDING->value,
                ]);
            }

            return $gateway->createPayment($locked, $payment);
        });
    }

    /**
     * 处理支付渠道回调。
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function handleCallback(string $provider, array $payload, array $headers, string $rawBody): Order
    {
        $gateway = $this->gateways->driver($provider);
        $callback = $gateway->verifyCallback($payload, $headers, $rawBody);

        return DB::transaction(function () use ($provider, $payload, $callback): Order {
            $payment = PaymentTransaction::query()
                ->where('provider', $provider)
                ->where('payment_no', $callback['payment_no'])
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '支付单不存在');
            }

            $order = Order::query()->where('ulid', $payment->order_id)->lockForUpdate()->firstOrFail();

            if ($callback['amount_minor'] !== $payment->amount_minor
                || $callback['currency'] !== $payment->currency
                || $payment->amount_minor !== $order->payable_amount_minor
                || $payment->currency !== $order->currency) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '支付金额或币种与订单不一致');
            }

            $payment->callback_data = $payload;

            // 已处理过的支付（成功或已退款）：直接返回，不重复履约。
            if (in_array($payment->status, [
                PaymentStatus::SUCCEEDED->value,
                PaymentStatus::REFUNDED->value,
                PaymentStatus::PARTIALLY_REFUNDED->value,
            ], true) || in_array($order->status, [
                OrderStatus::REFUNDING->value,
                OrderStatus::PARTIALLY_REFUNDED->value,
                OrderStatus::REFUNDED->value,
            ], true)) {
                $payment->save();

                return $order->load('items');
            }

            $duplicated = PaymentTransaction::query()
                ->where('provider', $provider)
                ->where('provider_transaction_id', $callback['provider_transaction_id'])
                ->where('ulid', '!=', $payment->ulid)
                ->exists();

            if ($duplicated) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '第三方交易号已被其他支付单使用');
            }

            if ($callback['status'] !== 'SUCCESS') {
                $payment->forceFill([
                    'provider_transaction_id' => $callback['provider_transaction_id'],
                    'status' => PaymentStatus::FAILED->value,
                ])->save();

                return $order->load('items');
            }

            $paidAt = $callback['paid_at'] !== null ? Carbon::parse($callback['paid_at']) : now();

            $payment->forceFill([
                'provider_transaction_id' => $callback['provider_transaction_id'],
                'status' => PaymentStatus::SUCCEEDED->value,
                'paid_at' => $paidAt,
            ])->save();

            $order->forceFill([
                'status' => OrderStatus::PAID->value,
                'paid_at' => $paidAt,
            ])->save();

            $fulfilled = $this->fulfill($order);

            $this->outbox->record(
                WebhookEventType::ORDER_PAID->value,
                'order',
                $order->ulid,
                $order->product_id,
                $order->tenant_id,
                [
                    'order_id' => $order->ulid,
                    'order_no' => $order->order_no,
                    'order_type' => $order->order_type,
                    'payable_amount_minor' => $order->payable_amount_minor,
                    'currency' => $order->currency,
                    'order_status' => $fulfilled->status,
                    'paid_at' => $paidAt->toIso8601String(),
                ],
            );

            return $fulfilled;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function rechargeResult(Order $order): array
    {
        if (OrderType::tryFrom($order->order_type) !== OrderType::RECHARGE) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '该订单不是积分充值订单');
        }

        $order->loadMissing('items');

        $items = [];

        foreach ($order->items as $item) {
            $lot = CreditLot::query()
                ->where('source_type', CreditSourceType::RECHARGE->value)
                ->where('source_ref_type', 'ORDER_ITEM')
                ->where('source_ref_id', $item->ulid)
                ->first();

            $ledger = $lot === null ? null : CreditLedgerEntry::query()
                ->where('credit_lot_id', $lot->ulid)
                ->where('entry_type', LedgerEntryType::CREDIT_GRANT->value)
                ->first();

            $snapshot = $item->snapshot ?? [];

            $items[] = [
                'order_item_id' => $item->ulid,
                'package_code' => $item->item_code,
                'credits' => (int) ($snapshot['credits'] ?? 0) * $item->quantity,
                'wallet_id' => $lot?->wallet_id,
                'credit_lot_id' => $lot?->ulid,
                'ledger_entry_id' => $ledger?->ulid,
                'status' => $lot?->status ?? 'PENDING',
                'granted_at' => $lot?->created_at?->toIso8601String(),
            ];
        }

        return [
            'order_id' => $order->ulid,
            'order_no' => $order->order_no,
            'order_status' => $order->status,
            'items' => $items,
        ];
    }

    private function fulfill(Order $order): Order
    {
        $order->loadMissing('items');

        $tenant = Tenant::query()->where('ulid', $order->tenant_id)->firstOrFail();
        $product = Product::query()->where('ulid', $order->product_id)->firstOrFail();

        if (OrderType::tryFrom($order->order_type) === OrderType::RECHARGE) {
            $this->fulfillRecharge($order, $tenant, $product);
        } else {
            $this->fulfillSubscription($order, $tenant, $product);
        }

        $order->forceFill([
            'status' => OrderStatus::FULFILLED->value,
            'fulfilled_at' => now(),
        ])->save();

        return $order;
    }

    private function fulfillRecharge(Order $order, Tenant $tenant, Product $product): void
    {
        foreach ($order->items as $item) {
            $snapshot = $item->snapshot ?? [];
            $credits = (int) ($snapshot['credits'] ?? 0) * $item->quantity;

            if ($credits <= 0) {
                continue;
            }

            $this->credits->grant($tenant, $product, $credits, CreditSourceType::RECHARGE, [
                'source_ref_type' => 'ORDER_ITEM',
                'source_ref_id' => $item->ulid,
                'source_line_key' => 'order:' . $order->ulid . ':' . $item->ulid,
                'valid_days' => $snapshot['validity_days'] ?? null,
                'description' => '充值订单支付成功发放积分',
                'metadata' => [
                    'order_id' => $order->ulid,
                    'order_no' => $order->order_no,
                    'package_code' => $item->item_code,
                ],
            ]);
        }
    }

    private function fulfillSubscription(Order $order, Tenant $tenant, Product $product): void
    {
        $item = $order->items->first();
        if ($item === null) {
            throw ApiException::make(ApiErrorCode::INTERNAL_ERROR, '套餐订单缺少明细');
        }

        $plan = Plan::query()->where('ulid', $item->item_id)->firstOrFail();
        $priceId = $item->snapshot['price']['plan_price_id'] ?? null;
        $price = $priceId === null ? null : PlanPrice::query()->where('ulid', $priceId)->first();

        // 同一租户同一产品只允许一个有效订阅：已有则按续费处理。
        $existing = $this->subscriptions->usableFor($product, $tenant);

        if ($existing !== null) {
            $this->subscriptions->renew($existing);

            return;
        }

        $this->subscriptions->subscribe($tenant, $product, $plan, $price, false);
    }
}
