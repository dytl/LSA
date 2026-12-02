<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Modules\Billing\Enums\SubscriptionStatus;
use Modules\Billing\Models\Entitlement;
use Modules\Billing\Models\Plan;
use Modules\Billing\Models\PlanPrice;
use Modules\Billing\Services\PlanService;
use Modules\Billing\Services\SubscriptionService;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\Tenant;
use Modules\Tenants\Services\TenantProvisioningService;
use Tests\TestCase;
use Throwable;

class SubscriptionEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private Product $productA;

    private ProductCredential $credentialA;

    private string $secretA;

    private Product $productB;

    private ProductCredential $credentialB;

    private string $secretB;

    private Entitlement $boolEntitlement;

    private Entitlement $quotaEntitlement;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过订阅与权益测试：' . $e->getMessage());
        }

        [$this->productA, $this->credentialA, $this->secretA] = $this->createProduct('billing_a');
        [$this->productB, $this->credentialB, $this->secretB] = $this->createProduct('billing_b');

        $this->boolEntitlement = Entitlement::query()->create([
            'entitlement_code' => 'feature_report',
            'entitlement_name' => '报表功能',
            'entitlement_type' => 'BOOLEAN',
            'status' => 1,
        ]);

        $this->quotaEntitlement = Entitlement::query()->create([
            'entitlement_code' => 'api_calls',
            'entitlement_name' => 'API 调用次数',
            'entitlement_type' => 'QUOTA',
            'unit' => '次',
            'status' => 1,
        ]);
    }

    public function test_plans_are_scoped_to_current_product(): void
    {
        $this->createPlan($this->productA, 'plan_a', 'A 套餐');
        $this->createPlan($this->productB, 'plan_b', 'B 套餐');

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/products/current/plans')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.plan_code', 'plan_a');

        $this->getSigned($this->credentialB, $this->secretB, '/api/v1/products/current/plans')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.plan_code', 'plan_b');
    }

    public function test_subscription_snapshot_is_not_changed_by_plan_update(): void
    {
        [$tenant, $plan, $price] = $this->subscribeTenant($this->productA, 'ext_snapshot');

        $subscription = app(SubscriptionService::class)->subscribe($tenant, $this->productA, $plan, $price);

        $this->assertSame(2, $subscription->entitlementSnapshots()->count());
        $this->assertSame(100, (int) $subscription->entitlementSnapshots()
            ->where('entitlement_code', 'api_calls')->value('limit_value'));

        // 套餐后续调整：权益额度改为 50，并新增价格。
        app(PlanService::class)->update($plan, [
            'plan_code' => $plan->plan_code,
            'plan_name' => 'A 套餐（调整）',
            'billing_cycle' => 'month',
            'entitlements' => [
                ['entitlement_id' => $this->boolEntitlement->ulid, 'limit_value' => 0, 'limit_mode' => 'HARD', 'period' => 'month'],
                ['entitlement_id' => $this->quotaEntitlement->ulid, 'limit_value' => 50, 'limit_mode' => 'HARD', 'period' => 'month'],
            ],
            'prices' => [[
                'price_code' => 'price_a_v2',
                'billing_cycle' => 'month',
                'amount_minor' => 19900,
                'currency' => 'CNY',
            ]],
        ]);

        // 已生效订阅仍使用快照额度和快照价格。
        $this->assertSame(100, (int) $subscription->fresh()->entitlementSnapshots()
            ->where('entitlement_code', 'api_calls')->value('limit_value'));
        $this->assertSame(9900, (int) ($subscription->fresh()->plan_snapshot['price']['amount_minor'] ?? 0));

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/' . $tenant->ulid . '/entitlements')
            ->assertOk()
            ->assertJsonPath('data.subscription_status', 'ACTIVE')
            ->assertJsonFragment(['code' => 'api_calls', 'limit' => 100]);
    }

    public function test_subscription_state_transitions_control_entitlements(): void
    {
        [$tenant, $plan, $price] = $this->subscribeTenant($this->productA, 'ext_states');
        $subscriptions = app(SubscriptionService::class);
        $subscription = $subscriptions->subscribe($tenant, $this->productA, $plan, $price);

        $uri = '/api/v1/tenants/' . $tenant->ulid . '/entitlements';

        $subscriptions->pause($subscription);
        $this->getSigned($this->credentialA, $this->secretA, $uri)
            ->assertOk()
            ->assertJsonPath('data.subscription_status', 'PAUSED')
            ->assertJsonCount(0, 'data.items');

        $subscriptions->renew($subscription->fresh());
        $this->getSigned($this->credentialA, $this->secretA, $uri)
            ->assertOk()
            ->assertJsonPath('data.subscription_status', 'ACTIVE')
            ->assertJsonCount(2, 'data.items');

        $subscriptions->cancel($subscription->fresh());
        $this->getSigned($this->credentialA, $this->secretA, $uri)
            ->assertOk()
            ->assertJsonPath('data.subscription_status', 'CANCELED')
            ->assertJsonCount(0, 'data.items');
    }

    public function test_expired_subscription_loses_entitlements(): void
    {
        [$tenant, $plan, $price] = $this->subscribeTenant($this->productA, 'ext_expired');
        $subscription = app(SubscriptionService::class)->subscribe($tenant, $this->productA, $plan, $price);

        $subscription->forceFill([
            'current_period_end' => now()->subDay(),
            'auto_renew' => 0,
        ])->save();

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/' . $tenant->ulid . '/entitlements')
            ->assertOk()
            ->assertJsonPath('data.subscription_status', 'EXPIRED')
            ->assertJsonCount(0, 'data.items');

        $this->assertSame(
            SubscriptionStatus::EXPIRED->value,
            $subscription->fresh()->status,
        );

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/' . $tenant->ulid . '/subscription')
            ->assertOk()
            ->assertJsonPath('data.subscription.status', 'EXPIRED');
    }

    public function test_entitlement_check_for_boolean_and_quota(): void
    {
        [$tenant, $plan, $price] = $this->subscribeTenant($this->productA, 'ext_check');
        app(SubscriptionService::class)->subscribe($tenant, $this->productA, $plan, $price);

        $this->postSigned($this->credentialA, $this->secretA, '/api/v1/entitlements/check', [
            'tenant_id' => $tenant->ulid,
            'entitlement_code' => 'feature_report',
        ])->assertOk()->assertJsonPath('data.allowed', true)->assertJsonPath('data.code', 'ALLOWED');

        $this->postSigned($this->credentialA, $this->secretA, '/api/v1/entitlements/check', [
            'tenant_id' => $tenant->ulid,
            'entitlement_code' => 'api_calls',
            'quantity' => 100,
        ])->assertOk()->assertJsonPath('data.allowed', true)->assertJsonPath('data.remaining', 100);

        $this->postSigned($this->credentialA, $this->secretA, '/api/v1/entitlements/check', [
            'tenant_id' => $tenant->ulid,
            'entitlement_code' => 'api_calls',
            'quantity' => 101,
        ])->assertOk()->assertJsonPath('data.allowed', false)->assertJsonPath('data.code', 'ENTITLEMENT_DENIED');
    }

    public function test_cannot_read_other_products_tenant_entitlements(): void
    {
        [$tenantB, $planB, $priceB] = $this->subscribeTenant($this->productB, 'ext_b_entitlement');
        app(SubscriptionService::class)->subscribe($tenantB, $this->productB, $planB, $priceB);

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/' . $tenantB->ulid . '/entitlements')
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_PRODUCT_MISMATCH');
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
     * @return array{0: Tenant, 1: Plan, 2: PlanPrice}
     */
    private function subscribeTenant(Product $product, string $externalTenantId): array
    {
        $tenant = app(TenantProvisioningService::class)->createOrResolve($product, [
            'external_tenant_id' => $externalTenantId,
            'tenant_name' => '测试租户',
        ])['tenant'];

        [$plan, $price] = $this->createPlan($product, 'plan_' . $externalTenantId, '测试套餐');

        return [$tenant, $plan, $price];
    }

    /**
     * @return array{0: Plan, 1: PlanPrice}
     */
    private function createPlan(Product $product, string $code, string $name): array
    {
        $plan = app(PlanService::class)->create([
            'plan_code' => $code,
            'plan_name' => $name,
            'billing_cycle' => 'month',
            'status' => 1,
            'product_ids' => [$product->ulid],
            'prices' => [[
                'price_code' => $code . '_month',
                'billing_cycle' => 'month',
                'amount_minor' => 9900,
                'currency' => 'CNY',
                'trial_days' => 0,
            ]],
            'entitlements' => [
                ['entitlement_id' => $this->boolEntitlement->ulid, 'limit_value' => 0, 'limit_mode' => 'HARD', 'period' => 'month'],
                ['entitlement_id' => $this->quotaEntitlement->ulid, 'limit_value' => 100, 'limit_mode' => 'HARD', 'period' => 'month'],
            ],
        ]);

        return [$plan, $plan->prices()->firstOrFail()];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(ProductCredential $credential, string $secret, string $uri, array $payload): \Illuminate\Testing\TestResponse
    {
        $body = json_encode($payload);

        return $this->json('POST', $uri, $payload, $this->signedHeaders($credential, $secret, 'POST', $uri, $body));
    }

    private function getSigned(ProductCredential $credential, string $secret, string $uri): \Illuminate\Testing\TestResponse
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
