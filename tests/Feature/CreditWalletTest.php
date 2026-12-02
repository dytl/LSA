<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Modules\Credits\Enums\CreditLotStatus;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Services\CreditService;
use Modules\Credits\Services\WalletService;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\ProductTenant;
use Modules\Tenants\Models\Tenant;
use Modules\Tenants\Services\TenantProvisioningService;
use Tests\TestCase;
use Throwable;

class CreditWalletTest extends TestCase
{
    use RefreshDatabase;

    private Product $productA;

    private ProductCredential $credentialA;

    private string $secretA;

    private Product $productB;

    private ProductCredential $credentialB;

    private string $secretB;

    private Tenant $tenant;

    private CreditService $credits;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过积分钱包测试：' . $e->getMessage());
        }

        [$this->productA, $this->credentialA, $this->secretA] = $this->createProduct('credit_a');
        [$this->productB, $this->credentialB, $this->secretB] = $this->createProduct('credit_b');

        $this->tenant = Tenant::query()->create([
            'tenant_code' => 'tenant_credit',
            'tenant_name' => '积分测试租户',
            'status' => 1,
        ]);

        $this->credits = app(CreditService::class);
    }

    public function test_each_tenant_and_product_has_isolated_wallet(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);
        $this->credits->grant($this->tenant, $this->productB, 50, CreditSourceType::GIFT);

        $wallets = app(WalletService::class);
        $walletA = $wallets->find($this->tenant, $this->productA);
        $walletB = $wallets->find($this->tenant, $this->productB);

        $this->assertNotNull($walletA);
        $this->assertNotNull($walletB);
        $this->assertNotSame($walletA->ulid, $walletB->ulid);
        $this->assertSame(100, $walletA->total_balance);
        $this->assertSame(50, $walletB->total_balance);

        // 产品 A 的余额不能用于产品 B。
        $this->credits->consume($this->tenant, $this->productA, 100);
        $this->assertSame(0, $walletA->fresh()->total_balance);
        $this->assertSame(50, $walletB->fresh()->total_balance);
    }

    public function test_wallet_api_is_scoped_to_current_product(): void
    {
        $tenant = app(TenantProvisioningService::class)->createOrResolve($this->productA, [
            'external_tenant_id' => 'ext_wallet_api',
            'tenant_name' => '钱包 API 租户',
        ])['tenant'];

        // 同一租户额外映射到产品 B，用于验证两个产品的钱包互相隔离。
        ProductTenant::query()->create([
            'tenant_id' => $tenant->ulid,
            'product_id' => $this->productB->ulid,
            'external_tenant_id' => 'ext_wallet_api_b',
            'status' => 1,
        ]);

        $this->credits->grant($tenant, $this->productA, 120, CreditSourceType::GIFT);
        $this->credits->grant($tenant, $this->productB, 30, CreditSourceType::GIFT);

        $this->getSigned($this->credentialA, $this->secretA, '/api/v1/tenants/' . $tenant->ulid . '/wallet')
            ->assertOk()
            ->assertJsonPath('data.total_balance', 120)
            ->assertJsonPath('data.available_balance', 120)
            ->assertJsonPath('data.product_id', $this->productA->ulid);

        $this->getSigned($this->credentialB, $this->secretB, '/api/v1/tenants/' . $tenant->ulid . '/wallet')
            ->assertOk()
            ->assertJsonPath('data.total_balance', 30);
    }

    public function test_fefo_consumes_earliest_expiring_lot_first(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::RECHARGE, ['valid_days' => 10]);
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::RECHARGE, ['valid_days' => 30]);

        $result = $this->credits->consume($this->tenant, $this->productA, 120);

        $this->assertSame(120, $result['consumed']);
        $this->assertSame(2, count($result['allocations']));
        $this->assertSame(100, $result['allocations'][0]['credits']);
        $this->assertSame(20, $result['allocations'][1]['credits']);

        $lots = CreditLot::query()->where('ulid', $result['allocations'][0]['lot_id'])->firstOrFail();
        $this->assertSame(CreditLotStatus::DEPLETED->value, $lots->status);
        $this->assertSame(0, $lots->remaining_credits);
    }

    public function test_expired_lot_cannot_be_consumed(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT, [
            'expires_at' => now()->subDay(),
        ]);

        try {
            $this->credits->consume($this->tenant, $this->productA, 100);
            $this->fail('过期批次不应可消费');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::INSUFFICIENT_CREDITS, $e->errorCode);
        }

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);
        $this->assertSame(100, $wallet->total_balance);
    }

    public function test_balance_reconciles_with_ledger_and_lots(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::RECHARGE);
        $this->credits->grant($this->tenant, $this->productA, 50, CreditSourceType::GIFT);
        $this->credits->consume($this->tenant, $this->productA, 30);

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);

        $ledgerSum = (int) CreditLedgerEntry::query()->where('wallet_id', $wallet->ulid)->sum('balance_delta');
        $lotSum = (int) CreditLot::query()->where('wallet_id', $wallet->ulid)->sum('remaining_credits');

        $this->assertSame(120, $wallet->total_balance);
        $this->assertSame($wallet->total_balance, $ledgerSum);
        $this->assertSame($wallet->total_balance, $lotSum);
        $this->assertSame(3, CreditLedgerEntry::query()->where('wallet_id', $wallet->ulid)->count());
    }

    public function test_concurrent_guard_prevents_negative_balance(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);

        try {
            $this->credits->consume($this->tenant, $this->productA, 150);
            $this->fail('余额不足时不应扣减');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::INSUFFICIENT_CREDITS, $e->errorCode);
        }

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);
        $this->assertSame(100, $wallet->total_balance);
        $this->assertGreaterThanOrEqual($wallet->frozen_balance, $wallet->total_balance);
    }

    public function test_expiry_job_reduces_balance_and_writes_ledger(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 80, CreditSourceType::GIFT, [
            'expires_at' => now()->subHour(),
        ]);
        $this->credits->grant($this->tenant, $this->productA, 20, CreditSourceType::GIFT);

        $expired = $this->credits->expireAll();

        $this->assertSame(80, $expired);

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);
        $this->assertSame(20, $wallet->total_balance);
        $this->assertSame(0, (int) CreditLot::query()
            ->where('wallet_id', $wallet->ulid)
            ->where('status', CreditLotStatus::EXPIRED->value)
            ->sum('remaining_credits'));
        $this->assertSame(-80, (int) CreditLedgerEntry::query()
            ->where('wallet_id', $wallet->ulid)
            ->where('entry_type', 'EXPIRE')
            ->sum('balance_delta'));
    }

    public function test_manual_compensation_is_idempotent_by_source_key(): void
    {
        $options = [
            'source_ref_type' => 'MANUAL_GRANT',
            'source_ref_id' => 'CMP0001',
            'source_line_key' => 'manual',
        ];

        $first = $this->credits->compensate($this->tenant, $this->productA, 60, $options);
        $second = $this->credits->compensate($this->tenant, $this->productA, 60, $options);

        $this->assertSame($first->ulid, $second->ulid);

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);
        $this->assertSame(60, $wallet->total_balance);
        $this->assertSame(1, CreditLot::query()->where('wallet_id', $wallet->ulid)->count());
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

    private function getSigned(ProductCredential $credential, string $secret, string $uri): \Illuminate\Testing\TestResponse
    {
        $timestamp = (string) time();
        $nonce = (string) Str::ulid();

        $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
        $query = parse_url($uri, PHP_URL_QUERY) ?: null;
        $canonical = RequestSignature::canonical('GET', $path, $query, $timestamp, $nonce, '');

        return $this->get($uri, [
            'Authorization' => 'LSA-HMAC',
            'X-LSA-Key-Id' => $credential->key_id,
            'X-LSA-Timestamp' => $timestamp,
            'X-LSA-Nonce' => $nonce,
            'X-LSA-Signature' => RequestSignature::sign($secret, $canonical),
            'Accept' => 'application/json',
        ]);
    }
}
