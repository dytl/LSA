<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Billing\Enums\SubscriptionStatus;
use Modules\Billing\Models\Subscription;
use Modules\Billing\Services\PlanService;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Enums\PaymentStatus;
use Modules\Commerce\Enums\RefundStatus;
use Modules\Commerce\Models\CreditPackage;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\PaymentTransaction;
use Modules\Commerce\Models\Refund;
use Modules\Commerce\Services\OrderService;
use Modules\Commerce\Services\PaymentService;
use Modules\Commerce\Services\RefundService;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Services\WalletService;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\Tenant;
use Modules\Tenants\Services\TenantProvisioningService;
use Tests\TestCase;
use Throwable;

class OrderPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private ProductCredential $credential;

    private string $secret;

    private Tenant $tenant;

    private OrderService $orders;

    private PaymentService $payments;

    private RefundService $refunds;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过订单支付测试：' . $e->getMessage());
        }

        [$this->product, $this->credential, $this->secret] = $this->createProduct('commerce_a');

        $this->tenant = app(TenantProvisioningService::class)->createOrResolve($this->product, [
            'external_tenant_id' => 'ext_commerce',
            'tenant_name' => '订单支付测试租户',
        ])['tenant'];

        CreditPackage::query()->create([
            'product_id' => $this->product->ulid,
            'package_code' => 'CREDIT_5000',
            'package_name' => '5000 积分礼包',
            'credits' => 5000,
            'price_minor' => 9900,
            'currency' => 'CNY',
            'validity_days' => 365,
            'status' => 1,
        ]);

        app(PlanService::class)->create([
            'plan_code' => 'pro_monthly',
            'plan_name' => '专业版月付',
            'billing_cycle' => 'month',
            'status' => 1,
            'product_ids' => [$this->product->ulid],
            'prices' => [[
                'price_code' => 'pro_monthly_cny',
                'billing_cycle' => 'month',
                'amount_minor' => 9900,
                'currency' => 'CNY',
                'effective_from' => now()->subDay(),
            ]],
        ]);

        $this->orders = app(OrderService::class);
        $this->payments = app(PaymentService::class);
        $this->refunds = app(RefundService::class);
    }

    public function test_recharge_order_uses_server_price_and_saves_snapshot(): void
    {
        $order = $this->createRechargeOrder('order_key_1');

        $this->assertSame(9900, $order->payable_amount_minor);
        $this->assertSame(9900, $order->total_amount_minor);
        $this->assertSame(OrderStatus::PENDING_PAYMENT->value, $order->status);

        $item = $order->items->firstOrFail();
        $this->assertSame('CREDIT_5000', $item->item_code);
        $this->assertSame(5000, $item->snapshot['credits']);
        $this->assertSame(9900, $item->snapshot['price_minor']);
        $this->assertSame(365, $item->snapshot['validity_days']);
    }

    public function test_order_creation_is_idempotent(): void
    {
        $first = $this->createRechargeOrder('order_key_2');
        $second = $this->createRechargeOrder('order_key_2');

        $this->assertSame($first->ulid, $second->ulid);
        $this->assertSame(1, Order::query()->count());

        try {
            $this->orders->create($this->product, $this->tenant, 'order_key_2', [
                'order_type' => 'RECHARGE',
                'items' => [[
                    'item_type' => 'CREDIT_PACKAGE',
                    'item_code' => 'CREDIT_5000',
                    'quantity' => 2,
                ]],
            ]);
            $this->fail('同一幂等键不同内容应报冲突');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::IDEMPOTENCY_CONFLICT, $e->errorCode);
        }
    }

    public function test_plan_order_activates_subscription_after_payment(): void
    {
        $order = $this->createPlanOrder('plan_key_1');
        $params = $this->payments->initiate($order);

        $paid = $this->pay($params['payment_no'], 9900, 'TX_PLAN_1');

        $this->assertSame(OrderStatus::FULFILLED->value, $paid->status);
        $this->assertNotNull($paid->paid_at);

        $subscription = Subscription::query()
            ->where('tenant_id', $this->tenant->ulid)
            ->where('product_id', $this->product->ulid)
            ->firstOrFail();

        $this->assertSame(SubscriptionStatus::ACTIVE->value, $subscription->status);
        $this->assertSame('pro_monthly', $subscription->plan_snapshot['plan']['plan_code']);

        $payment = PaymentTransaction::query()->firstOrFail();
        $this->assertSame(PaymentStatus::SUCCEEDED->value, $payment->status);
        $this->assertSame('TX_PLAN_1', $payment->provider_transaction_id);
    }

    public function test_recharge_payment_grants_credits_only_once_on_duplicate_callback(): void
    {
        $order = $this->createRechargeOrder('order_key_3');
        $params = $this->payments->initiate($order);

        $payload = [
            'payment_no' => $params['payment_no'],
            'provider_transaction_id' => 'TX_RECHARGE_1',
            'amount_minor' => 9900,
            'currency' => 'CNY',
            'status' => 'SUCCESS',
            'paid_at' => now()->toIso8601String(),
        ];

        $first = $this->handleCallback($payload);
        $second = $this->handleCallback($payload);

        $this->assertSame(OrderStatus::FULFILLED->value, $first->status);
        $this->assertSame(OrderStatus::FULFILLED->value, $second->status);

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(5000, $wallet->total_balance);
        $this->assertSame(1, CreditLot::query()->count());
        $this->assertSame(1, CreditLedgerEntry::query()->where('entry_type', 'CREDIT_GRANT')->count());

        $lot = CreditLot::query()->firstOrFail();
        $this->assertNotNull($lot->expires_at);
        $this->assertSame('RECHARGE', $lot->source_type);
    }

    public function test_payment_amount_mismatch_is_rejected(): void
    {
        $order = $this->createRechargeOrder('order_key_4');
        $params = $this->payments->initiate($order);

        try {
            $this->pay($params['payment_no'], 9800, 'TX_BAD_AMOUNT');
            $this->fail('支付金额与订单不一致必须被拒绝');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::INVALID_ARGUMENT, $e->errorCode);
        }

        $this->assertSame(OrderStatus::PENDING_PAYMENT->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING->value, PaymentTransaction::query()->firstOrFail()->status);
        $this->assertSame(0, CreditLot::query()->count());
    }

    public function test_recharge_refund_reverses_credits_without_editing_history(): void
    {
        $order = $this->createRechargeOrder('order_key_5');
        $params = $this->payments->initiate($order);
        $payload = [
            'payment_no' => $params['payment_no'],
            'provider_transaction_id' => 'TX_RECHARGE_2',
            'amount_minor' => 9900,
            'currency' => 'CNY',
            'status' => 'SUCCESS',
            'paid_at' => now()->toIso8601String(),
        ];

        $paid = $this->handleCallback($payload);
        $lot = CreditLot::query()->firstOrFail();

        $refund = $this->refunds->refund($paid->fresh(), 9900, 'CUSTOMER_REQUEST', 'refund_key_1');

        $this->assertSame(RefundStatus::SUCCEEDED->value, $refund->status);
        $this->assertSame(5000, $refund->credit_reversed);
        $this->assertNotNull($refund->provider_refund_id);

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(0, $wallet->total_balance);
        $this->assertSame(0, (int) $lot->fresh()->remaining_credits);
        $this->assertSame('DEPLETED', $lot->fresh()->status);

        // 原始发放流水仍在，退款只新增反向流水。
        $this->assertSame(1, CreditLedgerEntry::query()
            ->where('credit_lot_id', $lot->ulid)
            ->where('entry_type', 'CREDIT_GRANT')
            ->count());
        $this->assertSame(-5000, (int) CreditLedgerEntry::query()
            ->where('credit_lot_id', $lot->ulid)
            ->where('entry_type', 'REVERSAL')
            ->sum('balance_delta'));

        $this->assertSame(OrderStatus::REFUNDED->value, $paid->fresh()->status);
        $this->assertSame(
            PaymentStatus::REFUNDED->value,
            PaymentTransaction::query()->firstOrFail()->status,
        );

        // 退款后渠道重复回调不得重新入账。
        $this->handleCallback($payload);
        $this->assertSame(0, app(WalletService::class)->find($this->tenant, $this->product)->total_balance);
        $this->assertSame(OrderStatus::REFUNDED->value, $paid->fresh()->status);
    }

    public function test_partial_refund_reverses_proportional_credits(): void
    {
        $paid = $this->payRechargeOrder('order_key_6', 'TX_RECHARGE_3');

        $first = $this->refunds->refund($paid->fresh(), 4950, 'PARTIAL', 'refund_key_2');

        $this->assertSame(2500, $first->credit_reversed);
        $this->assertSame(2500, app(WalletService::class)->find($this->tenant, $this->product)->total_balance);
        $this->assertSame(OrderStatus::PARTIALLY_REFUNDED->value, $paid->fresh()->status);
        $this->assertSame(
            PaymentStatus::PARTIALLY_REFUNDED->value,
            PaymentTransaction::query()->firstOrFail()->status,
        );

        $second = $this->refunds->refund($paid->fresh(), 4950, 'PARTIAL_REST', 'refund_key_3');

        $this->assertSame(2500, $second->credit_reversed);
        $this->assertSame(0, app(WalletService::class)->find($this->tenant, $this->product)->total_balance);
        $this->assertSame(OrderStatus::REFUNDED->value, $paid->fresh()->status);
    }

    public function test_refund_is_rejected_when_purchased_credits_already_consumed(): void
    {
        $paid = $this->payRechargeOrder('order_key_7', 'TX_RECHARGE_4');
        $lot = CreditLot::query()->firstOrFail();
        $wallet = app(WalletService::class)->find($this->tenant, $this->product);

        // 模拟已消费 4000 积分，仅剩 1000 可用。
        $lot->forceFill(['remaining_credits' => 1000])->save();
        $wallet->forceFill(['total_balance' => 1000])->save();

        try {
            $this->refunds->refund($paid->fresh(), 9900, 'CUSTOMER_REQUEST', 'refund_key_4');
            $this->fail('已消费积分超过可退数量时必须拒绝退款');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::REFUND_NOT_ALLOWED, $e->errorCode);
        }

        $this->assertSame(0, Refund::query()->count());
        $this->assertSame(1000, app(WalletService::class)->find($this->tenant, $this->product)->total_balance);
    }

    public function test_refund_is_idempotent(): void
    {
        $paid = $this->payRechargeOrder('order_key_8', 'TX_RECHARGE_5');
        $lot = CreditLot::query()->firstOrFail();

        $first = $this->refunds->refund($paid->fresh(), 9900, 'CUSTOMER_REQUEST', 'refund_key_5');
        $second = $this->refunds->refund($paid->fresh(), 9900, 'CUSTOMER_REQUEST', 'refund_key_5');

        $this->assertSame($first->ulid, $second->ulid);
        $this->assertSame(1, Refund::query()->count());
        $this->assertSame(1, CreditLedgerEntry::query()
            ->where('credit_lot_id', $lot->ulid)
            ->where('entry_type', 'REVERSAL')
            ->count());
        $this->assertSame(0, app(WalletService::class)->find($this->tenant, $this->product)->total_balance);
    }

    public function test_plan_refund_cancels_subscription_without_credit_reversal(): void
    {
        $order = $this->createPlanOrder('plan_key_2');
        $params = $this->payments->initiate($order);
        $paid = $this->pay($params['payment_no'], 9900, 'TX_PLAN_2');

        $refund = $this->refunds->refund($paid->fresh(), 9900, 'CUSTOMER_REQUEST', 'refund_key_6');

        $this->assertSame(RefundStatus::SUCCEEDED->value, $refund->status);
        $this->assertSame(0, $refund->credit_reversed);
        $this->assertSame(OrderStatus::REFUNDED->value, $paid->fresh()->status);

        $subscription = Subscription::query()->firstOrFail();
        $this->assertSame(SubscriptionStatus::CANCELED->value, $subscription->status);
        $this->assertSame(0, CreditLedgerEntry::query()->count());
    }

    public function test_order_api_creates_pays_and_reports_recharge_result(): void
    {
        $created = $this->postSigned($this->credential, $this->secret, '/api/v1/orders', [
            'tenant_id' => $this->tenant->ulid,
            'order_type' => 'RECHARGE',
            'items' => [[
                'item_type' => 'CREDIT_PACKAGE',
                'item_code' => 'CREDIT_5000',
                'quantity' => 1,
            ]],
        ], ['Idempotency-Key' => 'api_order_1'])
            ->assertSuccessful()
            ->assertJsonPath('data.payable_amount_minor', 9900);

        $orderId = (string) $created->json('data.order_id');

        $payment = $this->postSigned($this->credential, $this->secret, '/api/v1/orders/' . $orderId . '/payment', [
            'tenant_id' => $this->tenant->ulid,
        ])->assertSuccessful();

        $paymentNo = (string) $payment->json('data.payment_no');
        $payload = [
            'payment_no' => $paymentNo,
            'provider_transaction_id' => 'TX_API_1',
            'amount_minor' => 9900,
            'currency' => 'CNY',
            'status' => 'SUCCESS',
            'paid_at' => now()->toIso8601String(),
        ];

        $this->postCallback($payload)->assertSuccessful();

        // 重复回调不重复入账。
        $this->postCallback($payload)->assertSuccessful();

        $this->getSigned(
            $this->credential,
            $this->secret,
            '/api/v1/orders/' . $orderId . '?tenant_id=' . $this->tenant->ulid,
        )->assertSuccessful()->assertJsonPath('data.status', 'FULFILLED');

        $this->getSigned(
            $this->credential,
            $this->secret,
            '/api/v1/orders/' . $orderId . '/recharge-result?tenant_id=' . $this->tenant->ulid,
        )->assertSuccessful()
            ->assertJsonPath('data.items.0.credits', 5000)
            ->assertJsonPath('data.order_status', 'FULFILLED');

        $this->assertSame(5000, app(WalletService::class)->find($this->tenant, $this->product)->total_balance);
        $this->assertSame(1, CreditLedgerEntry::query()->where('entry_type', 'CREDIT_GRANT')->count());
    }

    private function createRechargeOrder(string $key): Order
    {
        return $this->orders->create($this->product, $this->tenant, $key, [
            'order_type' => 'RECHARGE',
            'items' => [[
                'item_type' => 'CREDIT_PACKAGE',
                'item_code' => 'CREDIT_5000',
                'quantity' => 1,
            ]],
        ]);
    }

    private function createPlanOrder(string $key): Order
    {
        return $this->orders->create($this->product, $this->tenant, $key, [
            'order_type' => 'NEW',
            'items' => [[
                'item_type' => 'PLAN',
                'item_code' => 'pro_monthly',
                'quantity' => 1,
            ]],
        ]);
    }

    private function payRechargeOrder(string $key, string $transactionId): Order
    {
        $order = $this->createRechargeOrder($key);
        $params = $this->payments->initiate($order);

        return $this->pay($params['payment_no'], 9900, $transactionId);
    }

    private function pay(string $paymentNo, int $amountMinor, string $transactionId): Order
    {
        return $this->handleCallback([
            'payment_no' => $paymentNo,
            'provider_transaction_id' => $transactionId,
            'amount_minor' => $amountMinor,
            'currency' => 'CNY',
            'status' => 'SUCCESS',
            'paid_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function handleCallback(array $payload): Order
    {
        $body = (string) json_encode($payload);
        $timestamp = (string) time();
        $signature = hash_hmac(
            'sha256',
            $timestamp . '.' . hash('sha256', $body),
            (string) config('lsa.payments.gateways.sandbox.secret'),
        );

        return $this->payments->handleCallback('sandbox', $payload, [
            'x-payment-timestamp' => $timestamp,
            'x-payment-signature' => $signature,
        ], $body);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postCallback(array $payload): TestResponse
    {
        $body = (string) json_encode($payload);
        $timestamp = (string) time();
        $signature = hash_hmac(
            'sha256',
            $timestamp . '.' . hash('sha256', $body),
            (string) config('lsa.payments.gateways.sandbox.secret'),
        );

        return $this->call(
            'POST',
            '/api/v1/payments/callbacks/sandbox',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_PAYMENT_TIMESTAMP' => $timestamp,
                'HTTP_X_PAYMENT_SIGNATURE' => $signature,
            ],
            $body,
        );
    }

    /**
     * @return array{0: Product, 1: ProductCredential, 2: string}
     */
    private function createProduct(string $code): array
    {
        $product = Product::query()->create([
            'product_code' => $code,
            'product_name' => $code,
            'status' => 1,
        ]);

        $issued = app(ProductCredentialService::class)->issue($product);

        return [$product, $issued['credential'], $issued['secret']];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $extraHeaders
     */
    private function postSigned(
        ProductCredential $credential,
        string $secret,
        string $uri,
        array $payload,
        array $extraHeaders = [],
    ): TestResponse {
        $body = (string) json_encode($payload);

        return $this->json(
            'POST',
            $uri,
            $payload,
            array_merge($this->signedHeaders($credential, $secret, 'POST', $uri, $body), $extraHeaders),
        );
    }

    private function getSigned(
        ProductCredential $credential,
        string $secret,
        string $uri,
    ): TestResponse {
        return $this->get($uri, $this->signedHeaders($credential, $secret, 'GET', $uri, ''));
    }

    /**
     * @return array<string, string>
     */
    private function signedHeaders(
        ProductCredential $credential,
        string $secret,
        string $method,
        string $uri,
        string $body,
    ): array {
        $timestamp = (string) time();
        $nonce = (string) Str::ulid();

        $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
        $query = parse_url($uri, PHP_URL_QUERY) ?: null;
        $canonical = RequestSignature::canonical($method, $path, $query, $timestamp, $nonce, $body);

        return [
            'Authorization' => 'LSA-HMAC',
            'X-LSA-Key-Id' => $credential->key_id,
            'X-LSA-Timestamp' => $timestamp,
            'X-LSA-Nonce' => $nonce,
            'X-LSA-Signature' => RequestSignature::sign($secret, $canonical),
            'Accept' => 'application/json',
        ];
    }
}
