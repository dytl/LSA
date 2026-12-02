<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Services\CreditService;
use Modules\Credits\Services\WalletService;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\CreditReservationAllocation;
use Modules\Metering\Services\ReservationService;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\Tenant;
use Modules\Tenants\Services\TenantProvisioningService;
use Tests\TestCase;
use Throwable;

class ReservationTest extends TestCase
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

    private ReservationService $reservations;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过预扣测试：' . $e->getMessage());
        }

        [$this->productA, $this->credentialA, $this->secretA] = $this->createProduct('reserve_a');
        [$this->productB, $this->credentialB, $this->secretB] = $this->createProduct('reserve_b');

        $this->tenant = app(TenantProvisioningService::class)->createOrResolve($this->productA, [
            'external_tenant_id' => 'ext_reserve',
            'tenant_name' => '预扣测试租户',
        ])['tenant'];

        $this->credits = app(CreditService::class);
        $this->reservations = app(ReservationService::class);
    }

    public function test_create_freezes_credits_and_writes_ledger(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);

        $reservation = $this->reservations->create($this->tenant, $this->productA, null, [
            'request_id' => 'req_freeze_1',
            'estimated_credits' => 100,
        ]);

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);

        $this->assertSame(ReservationStatus::RESERVED->value, $reservation->status);
        $this->assertSame(100, $reservation->reserved_credits);
        $this->assertSame(100, $wallet->total_balance);
        $this->assertSame(100, $wallet->frozen_balance);
        $this->assertSame(0, $wallet->availableBalance());

        $lot = CreditLot::query()->firstOrFail();
        $this->assertSame(100, $lot->frozen_credits);
        $this->assertSame(1, CreditReservationAllocation::query()->count());

        $ledger = CreditLedgerEntry::query()->where('entry_type', 'RESERVE')->firstOrFail();
        $this->assertSame(0, $ledger->balance_delta);
        $this->assertSame(100, $ledger->frozen_delta);
        $this->assertSame($reservation->ulid, $ledger->reservation_id);
    }

    public function test_repeated_create_does_not_freeze_twice(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);

        $payload = ['request_id' => 'req_idem_1', 'estimated_credits' => 80];

        $first = $this->reservations->create($this->tenant, $this->productA, null, $payload);
        $second = $this->reservations->create($this->tenant, $this->productA, null, $payload);

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);

        $this->assertSame($first->ulid, $second->ulid);
        $this->assertSame(1, CreditReservation::query()->count());
        $this->assertSame(80, $wallet->frozen_balance);
        $this->assertSame(1, CreditLedgerEntry::query()->where('entry_type', 'RESERVE')->count());
    }

    public function test_same_request_id_with_different_content_is_conflict(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);

        $this->reservations->create($this->tenant, $this->productA, null, [
            'request_id' => 'req_conflict',
            'estimated_credits' => 10,
        ]);

        try {
            $this->reservations->create($this->tenant, $this->productA, null, [
                'request_id' => 'req_conflict',
                'estimated_credits' => 20,
            ]);
            $this->fail('同一 request_id 不同内容应报幂等冲突');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::IDEMPOTENCY_CONFLICT, $e->errorCode);
        }
    }

    public function test_insufficient_balance_creates_no_reservation(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 50, CreditSourceType::GIFT);

        try {
            $this->reservations->create($this->tenant, $this->productA, null, [
                'request_id' => 'req_insufficient',
                'estimated_credits' => 100,
            ]);
            $this->fail('余额不足不应创建预扣');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::INSUFFICIENT_CREDITS, $e->errorCode);
        }

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);
        $this->assertSame(0, $wallet->frozen_balance);
        $this->assertSame(0, CreditReservation::query()->count());
    }

    public function test_release_restores_balance_and_is_idempotent(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);

        $reservation = $this->reservations->create($this->tenant, $this->productA, null, [
            'request_id' => 'req_release',
            'estimated_credits' => 100,
        ]);

        $released = $this->reservations->release($reservation);

        $wallet = app(WalletService::class)->find($this->tenant, $this->productA);

        $this->assertSame(ReservationStatus::RELEASED->value, $released->status);
        $this->assertSame(0, $wallet->frozen_balance);
        $this->assertSame(100, $wallet->availableBalance());
        $this->assertSame(100, (int) CreditReservationAllocation::query()->value('released_credits'));
        $this->assertSame(0, (int) CreditLot::query()->value('frozen_credits'));

        $releasedAgain = $this->reservations->release($released->fresh());

        $this->assertSame(ReservationStatus::RELEASED->value, $releasedAgain->status);
        $this->assertSame(1, CreditLedgerEntry::query()->where('entry_type', 'RELEASE')->count());
        $this->assertSame(0, app(WalletService::class)->find($this->tenant, $this->productA)->frozen_balance);
    }

    public function test_reservation_freezes_earliest_expiring_lots_first(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::RECHARGE, ['valid_days' => 10]);
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::RECHARGE, ['valid_days' => 30]);

        $reservation = $this->reservations->create($this->tenant, $this->productA, null, [
            'request_id' => 'req_fefo',
            'estimated_credits' => 120,
        ]);

        $allocations = CreditReservationAllocation::query()
            ->where('reservation_id', $reservation->ulid)
            ->orderBy('id')
            ->get();

        $this->assertSame(2, $allocations->count());
        $this->assertSame(100, $allocations[0]->reserved_credits);
        $this->assertSame(20, $allocations[1]->reserved_credits);
    }

    public function test_lot_expiring_within_reservation_ttl_is_not_frozen(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT, [
            'expires_at' => now()->addMinutes(5),
        ]);

        try {
            $this->reservations->create($this->tenant, $this->productA, null, [
                'request_id' => 'req_short_lot',
                'estimated_credits' => 100,
            ]);
            $this->fail('预扣有效期内会过期的批次不应参与冻结');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::INSUFFICIENT_CREDITS, $e->errorCode);
        }
    }

    public function test_reservation_api_is_scoped_to_current_product(): void
    {
        $this->credits->grant($this->tenant, $this->productA, 100, CreditSourceType::GIFT);

        $created = $this->postSigned($this->credentialA, $this->secretA, '/api/v1/credits/reservations', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_1',
            'feature_code' => 'followup_strategy',
            'estimated_credits' => 60,
        ])->assertSuccessful()
            ->assertJsonPath('data.status', 'RESERVED')
            ->assertJsonPath('data.reserved_credits', 60)
            ->assertJsonPath('data.available_balance', 40);

        $reservationId = $created->json('data.reservation_id');
        $this->assertIsString($reservationId);

        // 其他产品不可查询该预扣。
        $this->getSigned($this->credentialB, $this->secretB, '/api/v1/credits/reservations/' . $reservationId)
            ->assertStatus(404)
            ->assertJsonPath('code', 'RESERVATION_NOT_FOUND');

        $this->postSigned($this->credentialA, $this->secretA, '/api/v1/credits/reservations/' . $reservationId . '/release', [])
            ->assertSuccessful()
            ->assertJsonPath('data.status', 'RELEASED')
            ->assertJsonPath('data.available_balance', 100);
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
