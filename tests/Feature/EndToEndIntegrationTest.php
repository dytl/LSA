<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Commerce\Models\CreditPackage;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Services\CreditService;
use Modules\Credits\Services\WalletService;
use Modules\Metering\Models\AiModel;
use Modules\Metering\Models\AiProvider;
use Modules\Metering\Models\CreditPricingRule;
use Modules\Metering\Models\ModelPricingVersion;
use Modules\Platform\Enums\DeliveryStatus;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Models\OutboxEvent;
use Modules\Platform\Models\WebhookDelivery;
use Modules\Platform\Models\WebhookEndpoint;
use Modules\Platform\Services\WebhookDispatcher;
use Modules\Platform\Services\WebhookSigner;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\Tenant;
use Tests\TestCase;
use Throwable;

/**
 * 阶段 10：产品接入全流程联调。
 *
 * 覆盖：开通租户、用户映射、充值下单、支付回调、预扣、多次用量、结算、
 * 超额补扣、积分不足、重复请求、Webhook 失败与重试、账务一致性、跨产品隔离。
 */
class EndToEndIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private ProductCredential $credential;

    private string $secret;

    private Product $otherProduct;

    private ProductCredential $otherCredential;

    private string $otherSecret;

    private string $featureCode = 'e2e_feature';

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过全流程联调测试：' . $e->getMessage());
        }

        [$this->product, $this->credential, $this->secret] = $this->createProduct('e2e_main');
        [$this->otherProduct, $this->otherCredential, $this->otherSecret] = $this->createProduct('e2e_other');

        CreditPackage::query()->create([
            'product_id' => $this->product->ulid,
            'package_code' => 'E2E_5000',
            'package_name' => '联调 5000 积分礼包',
            'credits' => 5000,
            'price_minor' => 9900,
            'currency' => 'CNY',
            'validity_days' => 365,
            'status' => 1,
        ]);

        $this->seedPricing();
    }

    public function test_full_flow_from_onboarding_to_settlement_and_webhook_retry(): void
    {
        // 1. 产品开通租户
        $tenantId = $this->postSigned($this->credential, $this->secret, '/api/v1/tenants', [
            'external_tenant_id' => 'ext_e2e_tenant',
            'tenant_name' => '全流程联调租户',
        ])->assertOk()->assertJsonPath('data.created', true)->json('data.tenant_id');

        // 2. 用户映射
        $this->postSigned($this->credential, $this->secret, '/api/v1/identity/user-mappings', [
            'tenant_id' => $tenantId,
            'external_user_id' => 'user_e2e_1',
            'display_name' => '联调用户',
        ])->assertOk()->assertJsonPath('data.created', true);

        // 3. 充值下单（重复提交同一幂等键返回同一订单）
        $orderPayload = [
            'tenant_id' => $tenantId,
            'order_type' => 'RECHARGE',
            'items' => [[
                'item_type' => 'CREDIT_PACKAGE',
                'item_code' => 'E2E_5000',
                'quantity' => 1,
            ]],
        ];

        $orderId = $this->postSigned(
            $this->credential,
            $this->secret,
            '/api/v1/orders',
            $orderPayload,
            ['Idempotency-Key' => 'e2e-order-1'],
        )->assertStatus(201)->json('data.order_id');

        $this->postSigned(
            $this->credential,
            $this->secret,
            '/api/v1/orders',
            $orderPayload,
            ['Idempotency-Key' => 'e2e-order-1'],
        )->assertSuccessful()->assertJsonPath('data.order_id', $orderId);

        // 4. 发起支付并回调（重复回调不重复入账）
        $paymentNo = $this->postSigned($this->credential, $this->secret, "/api/v1/orders/{$orderId}/payment", [
            'tenant_id' => $tenantId,
        ])->assertOk()->json('data.payment_no');

        $this->paymentCallback($paymentNo, 9900, 'provider_e2e_1')->assertSuccessful();
        $this->paymentCallback($paymentNo, 9900, 'provider_e2e_1')->assertSuccessful();

        $wallet = app(WalletService::class)->find(Tenant::query()->where('ulid', $tenantId)->firstOrFail(), $this->product);
        $this->assertSame(5000, $wallet->total_balance);
        $this->assertSame(1, CreditLot::query()->count());

        // 5. 预扣（重复请求不重复冻结）
        $reservationId = $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations', [
            'tenant_id' => $tenantId,
            'external_user_id' => 'user_e2e_1',
            'request_id' => 'req_e2e_1',
            'feature_code' => $this->featureCode,
            'estimated_credits' => 100,
        ])->assertStatus(201)->json('data.reservation_id');

        $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations', [
            'tenant_id' => $tenantId,
            'external_user_id' => 'user_e2e_1',
            'request_id' => 'req_e2e_1',
            'feature_code' => $this->featureCode,
            'estimated_credits' => 100,
        ])->assertSuccessful()->assertJsonPath('data.reservation_id', $reservationId);

        $this->assertSame(100, $wallet->refresh()->frozen_balance);

        // 6. 模拟 AI 调用：多次用量上报
        $this->reportUsage($tenantId, $reservationId, 'req_e2e_1', 1, 1000, 500)->assertStatus(201);
        $this->reportUsage($tenantId, $reservationId, 'req_e2e_1', 2, 2000, 1000)->assertStatus(201);

        // 重复上报同一 event_seq 不重复计费
        $this->reportUsage($tenantId, $reservationId, 'req_e2e_1', 2, 2000, 1000)->assertSuccessful();

        // 7. 结算，重复结算不重复扣积分
        $settlementId = $this->postSigned(
            $this->credential,
            $this->secret,
            "/api/v1/credits/reservations/{$reservationId}/settle",
            ['tenant_id' => $tenantId, 'request_id' => 'req_e2e_1', 'final' => true],
        )->assertOk()
            ->assertJsonPath('data.actual_credits', 6)
            ->assertJsonPath('data.released_credits', 94)
            ->json('data.settlement_id');

        $this->postSigned(
            $this->credential,
            $this->secret,
            "/api/v1/credits/reservations/{$reservationId}/settle",
            ['tenant_id' => $tenantId, 'request_id' => 'req_e2e_1', 'final' => true],
        )->assertOk()->assertJsonPath('data.settlement_id', $settlementId);

        $wallet->refresh();
        $this->assertSame(4994, $wallet->total_balance);
        $this->assertSame(0, $wallet->frozen_balance);

        // 8. Outbox 事件已由业务事务生成
        $eventTypes = OutboxEvent::query()->pluck('event_type')->all();
        $this->assertContains(WebhookEventType::ORDER_PAID->value, $eventTypes);
        $this->assertContains(WebhookEventType::WALLET_CREDITED->value, $eventTypes);
        $this->assertContains(WebhookEventType::CREDIT_SETTLED->value, $eventTypes);

        // 9. Webhook 失败不影响账务，可人工重试
        $endpointSecret = app(WebhookSigner::class)->generateSecret();
        $endpoint = WebhookEndpoint::query()->create([
            'product_id' => $this->product->ulid,
            'endpoint_url' => 'https://example.com/e2e/webhook',
            'signing_secret_encrypted' => app(WebhookSigner::class)->encrypt($endpointSecret),
            'event_types' => [
                WebhookEventType::ORDER_PAID->value,
                WebhookEventType::WALLET_CREDITED->value,
                WebhookEventType::CREDIT_SETTLED->value,
            ],
            'status' => 1,
        ]);

        $shouldFail = true;
        Http::fake(function () use (&$shouldFail) {
            return $shouldFail ? Http::response('server error', 500) : Http::response('OK', 200);
        });

        $dispatcher = app(WebhookDispatcher::class);
        $dispatcher->dispatchPending();

        $failed = WebhookDelivery::query()->where('status', DeliveryStatus::FAILED->value)->get();
        $this->assertGreaterThanOrEqual(3, $failed->count());
        $this->assertSame(4994, $wallet->refresh()->total_balance);

        // 接收方按 event_id 幂等：同一端点同一事件只有一条投递记录
        $this->assertSame($failed->count(), WebhookDelivery::query()->distinct()->count('event_id'));

        $shouldFail = false;
        $dispatcher->retry($failed->first());
        $dispatcher->dispatchPending();

        $this->assertSame(DeliveryStatus::SUCCEEDED->value, $failed->first()->refresh()->status);
        $this->assertSame(4994, $wallet->refresh()->total_balance);

        // 10. 跨产品隔离
        $this->getSigned($this->otherCredential, $this->otherSecret, '/api/v1/tenants/' . $tenantId)
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_PRODUCT_MISMATCH');

        // 11. 账务一致性
        $this->assertSame(
            (int) $wallet->total_balance,
            (int) CreditLot::query()->where('wallet_id', $wallet->ulid)->sum('remaining_credits'),
        );
        $this->assertSame(
            (int) $wallet->total_balance,
            (int) CreditLedgerEntry::query()->where('wallet_id', $wallet->ulid)->sum('balance_delta'),
        );
        $this->artisan('lsa:consistency:check')->assertExitCode(0);
    }

    public function test_overage_topup_and_insufficient_credits_are_handled(): void
    {
        $tenantId = $this->postSigned($this->credential, $this->secret, '/api/v1/tenants', [
            'external_tenant_id' => 'ext_e2e_overage',
            'tenant_name' => '超额补扣租户',
        ])->assertOk()->json('data.tenant_id');

        app(CreditService::class)->grant(
            Tenant::query()->where('ulid', $tenantId)->firstOrFail(),
            $this->product,
            100,
            CreditSourceType::GIFT,
        );

        // 积分不足
        $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations', [
            'tenant_id' => $tenantId,
            'request_id' => 'req_e2e_insufficient',
            'estimated_credits' => 500,
        ])->assertStatus(422)->assertJsonPath('code', 'INSUFFICIENT_CREDITS');

        // 实际用量超过预扣 → 要求补扣
        $reservationId = $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations', [
            'tenant_id' => $tenantId,
            'request_id' => 'req_e2e_overage',
            'feature_code' => $this->featureCode,
            'estimated_credits' => 5,
        ])->assertStatus(201)->json('data.reservation_id');

        $this->reportUsage($tenantId, $reservationId, 'req_e2e_overage', 1, 3000, 1500)->assertStatus(201);

        $this->postSigned(
            $this->credential,
            $this->secret,
            "/api/v1/credits/reservations/{$reservationId}/settle",
            ['tenant_id' => $tenantId, 'request_id' => 'req_e2e_overage', 'final' => true],
        )->assertStatus(409)
            ->assertJsonPath('code', 'RESERVATION_INSUFFICIENT')
            ->assertJsonPath('data.required_additional_credits', 1);

        $topupPayload = [
            'tenant_id' => $tenantId,
            'request_id' => 'req_e2e_overage',
            'additional_credits' => 1,
            'reason' => 'ACTUAL_USAGE_EXCEEDS_RESERVED',
        ];

        $this->postSigned(
            $this->credential,
            $this->secret,
            "/api/v1/credits/reservations/{$reservationId}/top-up",
            $topupPayload,
            ['Idempotency-Key' => 'e2e-topup-1'],
        )->assertOk()->assertJsonPath('data.reserved_credits', 6);

        // 重复补扣不重复冻结
        $this->postSigned(
            $this->credential,
            $this->secret,
            "/api/v1/credits/reservations/{$reservationId}/top-up",
            $topupPayload,
            ['Idempotency-Key' => 'e2e-topup-1'],
        )->assertOk()->assertJsonPath('data.reserved_credits', 6);

        $this->postSigned(
            $this->credential,
            $this->secret,
            "/api/v1/credits/reservations/{$reservationId}/settle",
            ['tenant_id' => $tenantId, 'request_id' => 'req_e2e_overage', 'final' => true],
        )->assertOk()->assertJsonPath('data.actual_credits', 6)->assertJsonPath('data.released_credits', 0);

        $this->artisan('lsa:consistency:check')->assertExitCode(0);
    }

    public function test_consistency_command_detects_corrupted_wallet(): void
    {
        $tenant = Tenant::query()->create([
            'tenant_code' => 'tenant_consistency',
            'tenant_name' => '一致性检查租户',
            'status' => 1,
        ]);

        app(CreditService::class)->grant($tenant, $this->product, 100, CreditSourceType::GIFT);

        $this->artisan('lsa:consistency:check')->assertExitCode(0);

        \Modules\Credits\Models\Wallet::query()->update(['total_balance' => 999]);

        $this->artisan('lsa:consistency:check')->assertExitCode(1);
    }

    private function reportUsage(
        string $tenantId,
        string $reservationId,
        string $requestId,
        int $seq,
        int $inputTokens,
        int $outputTokens,
    ): TestResponse {
        return $this->postSigned($this->credential, $this->secret, '/api/v1/usage/events', [
            'tenant_id' => $tenantId,
            'request_id' => $requestId,
            'event_seq' => $seq,
            'feature_code' => $this->featureCode,
            'reservation_id' => $reservationId,
            'model_code' => 'e2e-chat',
            'usage_status' => 'SUCCEEDED',
            'usage' => ['input_tokens' => $inputTokens, 'output_tokens' => $outputTokens],
        ]);
    }

    private function paymentCallback(string $paymentNo, int $amountMinor, string $transactionId): TestResponse
    {
        $payload = [
            'payment_no' => $paymentNo,
            'provider_transaction_id' => $transactionId,
            'amount_minor' => $amountMinor,
            'currency' => 'CNY',
            'status' => 'SUCCESS',
            'paid_at' => now()->toIso8601String(),
        ];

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

    private function seedPricing(): void
    {
        $provider = AiProvider::query()->create([
            'provider_code' => 'e2e_provider',
            'provider_name' => 'E2E Provider',
            'status' => 1,
        ]);

        $model = AiModel::query()->create([
            'provider_id' => $provider->ulid,
            'model_code' => 'e2e-chat',
            'model_name' => 'E2E Chat',
            'model_type' => 'TEXT',
            'billing_unit' => 'TOKEN',
            'status' => 1,
        ]);

        ModelPricingVersion::query()->create([
            'model_id' => $model->ulid,
            'version' => 1,
            'currency' => 'CNY',
            'input_price_per_million' => 2,
            'output_price_per_million' => 3,
            'effective_from' => now()->subHour(),
            'status' => 1,
            'created_at' => now(),
        ]);

        CreditPricingRule::query()->create([
            'product_id' => $this->product->ulid,
            'feature_code' => $this->featureCode,
            'model_id' => $model->ulid,
            'rule_code' => 'e2e_tokens',
            'version' => 1,
            'billing_mode' => 'TOKEN',
            'input_credit_rate' => 1000,
            'output_credit_rate' => 2000,
            'rounding_mode' => 'CEIL',
            'effective_from' => now()->subHour(),
            'status' => 1,
        ]);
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

    private function getSigned(ProductCredential $credential, string $secret, string $uri): TestResponse
    {
        return $this->get($uri, $this->signedHeaders($credential, $secret, 'GET', $uri, ''));
    }

    /**
     * @return array<string, string>
     */
    private function signedHeaders(ProductCredential $credential, string $secret, string $method, string $uri, string $body): array
    {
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
