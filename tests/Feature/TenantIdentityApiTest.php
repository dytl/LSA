<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\ProductTenant;
use Modules\Tenants\Models\ProductUserMapping;
use Modules\Tenants\Models\Tenant;
use Tests\TestCase;
use Throwable;

class TenantIdentityApiTest extends TestCase
{
    use RefreshDatabase;

    private Product $productA;

    private ProductCredential $credentialA;

    private string $secretA;

    private Product $productB;

    private ProductCredential $credentialB;

    private string $secretB;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过身份映射测试：' . $e->getMessage());
        }

        [$this->productA, $this->credentialA, $this->secretA] = $this->createProduct('product_a');
        [$this->productB, $this->credentialB, $this->secretB] = $this->createProduct('product_b');
    }

    public function test_tenant_provisioning_is_idempotent(): void
    {
        $payload = [
            'external_tenant_id' => 'store_group_10001',
            'external_tenant_code' => 'GROUP10001',
            'tenant_name' => '示例汽车销售集团',
        ];

        $first = $this->postSigned($this->credentialA, $this->secretA, '/api/v1/tenants', $payload)
            ->assertOk()
            ->assertJsonPath('data.created', true);

        $tenantId = $first->json('data.tenant_id');
        $this->assertIsString($tenantId);
        $this->assertSame(26, strlen($tenantId));

        $second = $this->postSigned($this->credentialA, $this->secretA, '/api/v1/tenants', $payload)
            ->assertOk()
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.tenant_id', $tenantId);

        $this->assertSame(1, Tenant::query()->count());
        $this->assertSame(1, ProductTenant::query()->count());
        $this->assertSame('ACTIVE', $second->json('data.mapping_status'));
    }

    public function test_same_external_tenant_in_different_products_is_isolated(): void
    {
        $payload = ['external_tenant_id' => 'ext_shared', 'tenant_name' => '共享外部编号'];

        $tenantA = $this->postSigned($this->credentialA, $this->secretA, '/api/v1/tenants', $payload)
            ->assertOk()
            ->json('data.tenant_id');

        $tenantB = $this->postSigned($this->credentialB, $this->secretB, '/api/v1/tenants', $payload)
            ->assertOk()
            ->json('data.tenant_id');

        $this->assertNotSame($tenantA, $tenantB);
        $this->assertSame(2, Tenant::query()->count());
        $this->assertSame(2, ProductTenant::query()->count());
    }

    public function test_cannot_read_other_products_tenant(): void
    {
        $tenantB = $this->postSigned(
            $this->credentialB,
            $this->secretB,
            '/api/v1/tenants',
            ['external_tenant_id' => 'ext_b_only', 'tenant_name' => 'B 产品租户'],
        )->assertOk()->json('data.tenant_id');

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/' . $tenantB)
            ->assertStatus(403)
            ->assertJsonPath('code', 'TENANT_PRODUCT_MISMATCH');

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/by-external-id/ext_b_only')
            ->assertStatus(404)
            ->assertJsonPath('code', 'TENANT_NOT_FOUND');

        $this->getSigned($this->credentialB, $this->secretB, '/api/v1/tenants/' . $tenantB)
            ->assertOk()
            ->assertJsonPath('data.tenant_id', $tenantB);
    }

    public function test_client_supplied_tenant_id_cannot_hijack_mapping(): void
    {
        $tenantB = $this->postSigned(
            $this->credentialB,
            $this->secretB,
            '/api/v1/tenants',
            ['external_tenant_id' => 'ext_b_hijack', 'tenant_name' => 'B 租户'],
        )->assertOk()->json('data.tenant_id');

        $response = $this->postSigned($this->credentialA, $this->secretA, '/api/v1/tenants', [
            'tenant_id' => $tenantB,
            'external_tenant_id' => 'ext_a_hijack',
            'tenant_name' => 'A 租户',
        ])->assertOk()->assertJsonPath('data.created', true);

        $this->assertNotSame($tenantB, $response->json('data.tenant_id'));
    }

    public function test_user_mapping_is_scoped_to_product_and_tenant(): void
    {
        $tenantA = $this->postSigned(
            $this->credentialA,
            $this->secretA,
            '/api/v1/tenants',
            ['external_tenant_id' => 'ext_a_user', 'tenant_name' => 'A 租户'],
        )->assertOk()->json('data.tenant_id');

        $tenantB = $this->postSigned(
            $this->credentialB,
            $this->secretB,
            '/api/v1/tenants',
            ['external_tenant_id' => 'ext_b_user', 'tenant_name' => 'B 租户'],
        )->assertOk()->json('data.tenant_id');

        $first = $this->postSigned($this->credentialA, $this->secretA, '/api/v1/identity/user-mappings', [
            'tenant_id' => $tenantA,
            'external_user_id' => 'employee_20001',
            'display_name' => '销售顾问',
        ])->assertOk()->assertJsonPath('data.created', true);

        $mappingId = $first->json('data.mapping_id');

        $this->postSigned($this->credentialA, $this->secretA, '/api/v1/identity/user-mappings', [
            'tenant_id' => $tenantA,
            'external_user_id' => 'employee_20001',
        ])->assertOk()
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.mapping_id', $mappingId);

        $this->assertSame(1, ProductUserMapping::query()->count());

        // 用 A 的凭证访问 B 的租户，必须被拒绝。
        $this->postSigned($this->credentialA, $this->secretA, '/api/v1/identity/user-mappings', [
            'tenant_id' => $tenantB,
            'external_user_id' => 'employee_20001',
        ])->assertStatus(403)->assertJsonPath('code', 'TENANT_PRODUCT_MISMATCH');

        $this->getSigned(
            $this->credentialA,
            $this->secretA,
            '/api/v1/identity/user-mappings/by-external-id/employee_20001?tenant_id=' . $tenantB,
        )->assertStatus(403)->assertJsonPath('code', 'TENANT_PRODUCT_MISMATCH');

        $this->getSigned(
            $this->credentialA,
            $this->secretA,
            '/api/v1/identity/user-mappings/by-external-id/employee_20001?tenant_id=' . $tenantA,
        )->assertOk()->assertJsonPath('data.mapping_id', $mappingId);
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
     */
    private function postSigned(
        ProductCredential $credential,
        string $secret,
        string $uri,
        array $payload,
    ): \Illuminate\Testing\TestResponse {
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
