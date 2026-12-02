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
use Modules\Metering\Enums\TopupStatus;
use Modules\Metering\Models\AiModel;
use Modules\Metering\Models\AiProvider;
use Modules\Metering\Models\CreditPricingRule;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\CreditReservationTopup;
use Modules\Metering\Models\ModelPricingVersion;
use Modules\Metering\Models\Settlement;
use Modules\Metering\Models\UsageEvent;
use Modules\Metering\Services\ReservationService;
use Modules\Metering\Services\ReservationTopupService;
use Modules\Metering\Services\SettlementService;
use Modules\Metering\Services\UsageEventService;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Modules\Tenants\Models\Tenant;
use Modules\Tenants\Services\TenantProvisioningService;
use Tests\TestCase;
use Throwable;

class UsageSettlementTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private ProductCredential $credential;

    private string $secret;

    private Product $otherProduct;

    private ProductCredential $otherCredential;

    private string $otherSecret;

    private Tenant $tenant;

    private string $featureCode = 'followup_strategy';

    private CreditService $credits;

    private ReservationService $reservations;

    private UsageEventService $usage;

    private SettlementService $settlements;

    private ReservationTopupService $topups;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过用量与结算测试：' . $e->getMessage());
        }

        [$this->product, $this->credential, $this->secret] = $this->createProduct('usage_a');
        [$this->otherProduct, $this->otherCredential, $this->otherSecret] = $this->createProduct('usage_b');

        $this->tenant = app(TenantProvisioningService::class)->createOrResolve($this->product, [
            'external_tenant_id' => 'ext_usage',
            'tenant_name' => '用量结算测试租户',
        ])['tenant'];

        $this->credits = app(CreditService::class);
        $this->reservations = app(ReservationService::class);
        $this->usage = app(UsageEventService::class);
        $this->settlements = app(SettlementService::class);
        $this->topups = app(ReservationTopupService::class);

        $this->seedPricing();
    }

    public function test_multiple_usage_events_are_aggregated_into_one_settlement(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_multi', 100);

        $this->report($reservation, 1, 1000, 500);
        $this->report($reservation, 2, 2000, 1000);

        $settlement = $this->settlements->settle($reservation->fresh(), true);

        $this->assertSame(2, $settlement->usage_event_count);
        $this->assertSame(100, $settlement->total_reserved_credits);
        $this->assertSame(6, $settlement->actual_credits);
        $this->assertSame(94, $settlement->released_credits);
        $this->assertSame('0.0105000000', (string) $settlement->model_cost_amount);
        $this->assertSame(2, $settlement->items()->count());

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(994, $wallet->total_balance);
        $this->assertSame(0, $wallet->frozen_balance);
        $this->assertSame(994, $wallet->availableBalance());

        $this->assertSame(2, UsageEvent::query()->where('status', 'SETTLED')->count());
        $this->assertSame(ReservationStatus::SETTLED->value, $reservation->fresh()->status);
    }

    public function test_duplicate_usage_event_is_not_billed_twice(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_duplicate', 100);

        $first = $this->report($reservation, 1, 1000, 500);
        $second = $this->report($reservation, 1, 1000, 500);

        $this->assertSame($first['event']->ulid, $second['event']->ulid);
        $this->assertFalse($second['created']);
        $this->assertSame(1, UsageEvent::query()->count());

        $settlement = $this->settlements->settle($reservation->fresh(), true);

        $this->assertSame(2, $settlement->actual_credits);
        $this->assertSame(98, $settlement->released_credits);
    }

    public function test_same_event_seq_with_different_content_is_rejected(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_conflict_usage', 100);

        $this->report($reservation, 1, 1000, 500);

        try {
            $this->report($reservation, 1, 2000, 1000);
            $this->fail('同一事件序号不同内容应报幂等冲突');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::USAGE_EVENT_DUPLICATE, $e->errorCode);
        }

        $this->assertSame(1, UsageEvent::query()->count());
    }

    public function test_settle_releases_difference_when_actual_below_reserved(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_release_diff', 100);

        $this->report($reservation, 1, 1000, 500);
        $settlement = $this->settlements->settle($reservation->fresh(), true);

        $this->assertSame(98, $settlement->released_credits);
        $this->assertSame(-98, (int) CreditLedgerEntry::query()
            ->where('entry_type', 'RELEASE')
            ->where('reservation_id', $reservation->ulid)
            ->sum('frozen_delta'));
    }

    public function test_settle_when_actual_equals_reserved(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_equal', 6);

        $this->report($reservation, 1, 1000, 500);
        $this->report($reservation, 2, 2000, 1000);

        $settlement = $this->settlements->settle($reservation->fresh(), true);

        $this->assertSame(6, $settlement->actual_credits);
        $this->assertSame(0, $settlement->released_credits);
        $this->assertSame(0, CreditLedgerEntry::query()
            ->where('entry_type', 'RELEASE')
            ->where('reservation_id', $reservation->ulid)
            ->count());

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(994, $wallet->total_balance);
        $this->assertSame(0, $wallet->frozen_balance);
    }

    public function test_actual_exceeding_reserved_requires_topup_then_settles(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_exceed', 5);

        $this->report($reservation, 1, 3000, 1500);

        try {
            $this->settlements->settle($reservation->fresh(), true);
            $this->fail('实际积分超过冻结额度时不应直接结算');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::RESERVATION_INSUFFICIENT, $e->errorCode);
            $this->assertSame(1, $e->data['required_additional_credits']);
        }

        $this->assertSame(ReservationStatus::AWAITING_TOPUP->value, $reservation->fresh()->status);
        $this->assertSame(0, Settlement::query()->count());
        $this->assertSame(5, app(WalletService::class)->find($this->tenant, $this->product)->frozen_balance);

        $topped = $this->topups->topUp($reservation->fresh(), [
            'additional_credits' => 1,
            'idempotency_key' => 'topup-key-1',
        ]);

        $this->assertSame(6, $topped->reserved_credits);
        $this->assertSame(1, $topped->topup_total_credits);
        $this->assertSame(ReservationStatus::RESERVED->value, $topped->status);
        $this->assertSame(6, app(WalletService::class)->find($this->tenant, $this->product)->frozen_balance);
        $this->assertSame(1, CreditLedgerEntry::query()->where('entry_type', 'TOPUP_RESERVE')->count());

        $settlement = $this->settlements->settle($topped->fresh(), true);

        $this->assertSame(6, $settlement->actual_credits);
        $this->assertSame(0, $settlement->released_credits);
        $this->assertSame(6, $settlement->total_reserved_credits);

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(994, $wallet->total_balance);
        $this->assertSame(0, $wallet->frozen_balance);
        $this->assertSame(TopupStatus::SUCCEEDED->value, CreditReservationTopup::query()->value('status'));
    }

    public function test_topup_insufficient_balance_never_goes_negative_or_settles(): void
    {
        $this->credits->grant($this->tenant, $this->product, 5, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_topup_insufficient', 5);

        $this->report($reservation, 1, 3000, 1500);

        try {
            $this->settlements->settle($reservation->fresh(), true);
            $this->fail('实际积分超过冻结额度时不应直接结算');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::RESERVATION_INSUFFICIENT, $e->errorCode);
        }

        try {
            $this->topups->topUp($reservation->fresh(), [
                'additional_credits' => 1,
                'idempotency_key' => 'topup-insufficient',
            ]);
            $this->fail('可用余额不足时补充预扣必须失败');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::INSUFFICIENT_CREDITS, $e->errorCode);
        }

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(5, $wallet->total_balance);
        $this->assertSame(5, $wallet->frozen_balance);
        $this->assertSame(0, $wallet->availableBalance());
        $this->assertSame(ReservationStatus::AWAITING_TOPUP->value, $reservation->fresh()->status);
        $this->assertSame(0, Settlement::query()->count());
        $this->assertSame(TopupStatus::INSUFFICIENT->value, CreditReservationTopup::query()->value('status'));
    }

    public function test_repeated_settle_returns_the_same_settlement(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_settle_twice', 100);

        $this->report($reservation, 1, 1000, 500);

        $first = $this->settlements->settle($reservation->fresh(), true);
        $ledgerCount = CreditLedgerEntry::query()->count();
        $second = $this->settlements->settle($reservation->fresh(), true);

        $this->assertSame($first->ulid, $second->ulid);
        $this->assertSame(1, Settlement::query()->count());
        $this->assertSame($ledgerCount, CreditLedgerEntry::query()->count());

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(998, $wallet->total_balance);
        $this->assertSame(0, $wallet->frozen_balance);
    }

    public function test_historical_settlement_is_not_affected_by_price_changes(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_history', 100);

        $this->report($reservation, 1, 1000, 500);
        $settlement = $this->settlements->settle($reservation->fresh(), true);
        $item = $settlement->items()->firstOrFail();
        $originalCredits = (int) $item->credit_amount;
        $originalVersion = $item->model_pricing_version_id;

        // 新增更贵的价格版本与规则版本，不影响历史结算。
        $model = AiModel::query()->where('model_code', 'deepseek-chat')->firstOrFail();
        ModelPricingVersion::query()->create([
            'model_id' => $model->ulid,
            'version' => 2,
            'currency' => 'CNY',
            'input_price_per_million' => 99,
            'output_price_per_million' => 99,
            'effective_from' => now()->subHour(),
            'status' => 1,
            'created_at' => now(),
        ]);

        CreditPricingRule::query()->create([
            'product_id' => $this->product->ulid,
            'feature_code' => $this->featureCode,
            'model_id' => $model->ulid,
            'rule_code' => 'followup_tokens',
            'version' => 2,
            'billing_mode' => 'TOKEN',
            'input_credit_rate' => 999999,
            'output_credit_rate' => 999999,
            'rounding_mode' => 'CEIL',
            'effective_from' => now()->subHour(),
            'status' => 1,
        ]);

        $this->assertSame($originalCredits, (int) $settlement->fresh()->items()->firstOrFail()->credit_amount);
        $this->assertSame($originalVersion, $settlement->fresh()->items()->firstOrFail()->model_pricing_version_id);

        $again = $this->settlements->settle($reservation->fresh(), true);
        $this->assertSame($settlement->ulid, $again->ulid);
        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $this->assertSame(998, $wallet->total_balance);

        try {
            $this->report($reservation, 2, 1000, 500);
            $this->fail('结算后不允许继续上报用量');
        } catch (ApiException $e) {
            $this->assertSame(ApiErrorCode::RESERVATION_ALREADY_SETTLED, $e->errorCode);
        }
    }

    public function test_wallet_lots_ledger_and_settlement_stay_consistent(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);
        $reservation = $this->newReservation('req_consistent', 100);

        $this->report($reservation, 1, 1000, 500);
        $this->report($reservation, 2, 2000, 1000);

        $settlement = $this->settlements->settle($reservation->fresh(), true);

        $wallet = app(WalletService::class)->find($this->tenant, $this->product);
        $lot = CreditLot::query()->where('wallet_id', $wallet->ulid)->firstOrFail();

        $this->assertSame(994, $wallet->total_balance);
        $this->assertSame(0, $wallet->frozen_balance);
        $this->assertSame(994, $lot->remaining_credits);
        $this->assertSame(0, $lot->frozen_credits);

        $this->assertSame(-6, (int) CreditLedgerEntry::query()
            ->where('reservation_id', $reservation->ulid)
            ->sum('balance_delta'));
        $this->assertSame(0, (int) CreditLedgerEntry::query()
            ->where('reservation_id', $reservation->ulid)
            ->sum('frozen_delta'));

        $this->assertSame(
            $settlement->total_reserved_credits,
            $settlement->actual_credits + $settlement->released_credits,
        );
    }

    public function test_usage_and_settlement_api_is_scoped_to_product(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);

        $created = $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_settle',
            'feature_code' => $this->featureCode,
            'estimated_credits' => 100,
        ])->assertSuccessful();

        $reservationId = (string) $created->json('data.reservation_id');

        $eventPayload = [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_settle',
            'event_seq' => 1,
            'feature_code' => $this->featureCode,
            'reservation_id' => $reservationId,
            'model_code' => 'deepseek-chat',
            'usage_status' => 'SUCCEEDED',
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
        ];

        $this->postSigned($this->credential, $this->secret, '/api/v1/usage/events', $eventPayload)
            ->assertStatus(201)
            ->assertJsonPath('data.event_seq', 1);

        $this->postSigned($this->credential, $this->secret, '/api/v1/usage/events', $eventPayload)
            ->assertSuccessful()
            ->assertJsonPath('data.event_seq', 1);

        $this->getSigned(
            $this->credential,
            $this->secret,
            '/api/v1/usage/requests/req_api_settle?tenant_id=' . $this->tenant->ulid,
        )->assertSuccessful()->assertJsonCount(1, 'data.events');

        // 其他产品不能结算该预扣：租户不属于当前产品。
        $this->postSigned($this->otherCredential, $this->otherSecret, '/api/v1/credits/reservations/' . $reservationId . '/settle', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_settle',
            'final' => true,
        ])->assertStatus(403)->assertJsonPath('code', 'TENANT_PRODUCT_MISMATCH');

        $settled = $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations/' . $reservationId . '/settle', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_settle',
            'final' => true,
        ])->assertSuccessful()
            ->assertJsonPath('data.actual_credits', 2)
            ->assertJsonPath('data.released_credits', 98);

        $settlementId = (string) $settled->json('data.settlement_id');

        $this->getSigned($this->otherCredential, $this->otherSecret, '/api/v1/settlements/' . $settlementId)
            ->assertStatus(404)
            ->assertJsonPath('code', 'SETTLEMENT_NOT_FOUND');

        $this->getSigned($this->credential, $this->secret, '/api/v1/settlements/' . $settlementId)
            ->assertSuccessful()
            ->assertJsonPath('data.actual_credits', 2);
    }

    public function test_topup_api_supplements_reserved_credits_idempotently(): void
    {
        $this->credits->grant($this->tenant, $this->product, 1000, CreditSourceType::GIFT);

        $created = $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_topup',
            'feature_code' => $this->featureCode,
            'estimated_credits' => 5,
        ])->assertSuccessful();

        $reservationId = (string) $created->json('data.reservation_id');

        $this->postSigned($this->credential, $this->secret, '/api/v1/usage/events', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_topup',
            'event_seq' => 1,
            'feature_code' => $this->featureCode,
            'reservation_id' => $reservationId,
            'model_code' => 'deepseek-chat',
            'usage_status' => 'SUCCEEDED',
            'usage' => ['input_tokens' => 3000, 'output_tokens' => 1500],
        ])->assertStatus(201);

        $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations/' . $reservationId . '/settle', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_topup',
            'final' => true,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'RESERVATION_INSUFFICIENT')
            ->assertJsonPath('data.required_additional_credits', 1);

        $topupPayload = [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_topup',
            'additional_credits' => 1,
            'reason' => 'ACTUAL_USAGE_EXCEEDS_RESERVED',
        ];

        $this->postSigned(
            $this->credential,
            $this->secret,
            '/api/v1/credits/reservations/' . $reservationId . '/top-up',
            $topupPayload,
            ['Idempotency-Key' => 'api-topup-1'],
        )->assertSuccessful()
            ->assertJsonPath('data.reserved_credits', 6)
            ->assertJsonPath('data.additional_reserved_credits', 1);

        // 重复提交同一幂等键不重复冻结。
        $this->postSigned(
            $this->credential,
            $this->secret,
            '/api/v1/credits/reservations/' . $reservationId . '/top-up',
            $topupPayload,
            ['Idempotency-Key' => 'api-topup-1'],
        )->assertSuccessful()
            ->assertJsonPath('data.reserved_credits', 6);

        $this->assertSame(6, app(WalletService::class)->find($this->tenant, $this->product)->frozen_balance);
        $this->assertSame(1, CreditLedgerEntry::query()->where('entry_type', 'TOPUP_RESERVE')->count());

        $this->postSigned($this->credential, $this->secret, '/api/v1/credits/reservations/' . $reservationId . '/settle', [
            'tenant_id' => $this->tenant->ulid,
            'request_id' => 'req_api_topup',
            'final' => true,
        ])->assertSuccessful()
            ->assertJsonPath('data.actual_credits', 6)
            ->assertJsonPath('data.released_credits', 0);
    }

    private function seedPricing(): void
    {
        $provider = AiProvider::query()->create([
            'provider_code' => 'deepseek',
            'provider_name' => 'DeepSeek',
            'status' => 1,
        ]);

        $model = AiModel::query()->create([
            'provider_id' => $provider->ulid,
            'model_code' => 'deepseek-chat',
            'model_name' => 'DeepSeek Chat',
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
            'rule_code' => 'followup_tokens',
            'version' => 1,
            'billing_mode' => 'TOKEN',
            'input_credit_rate' => 1000,
            'output_credit_rate' => 2000,
            'rounding_mode' => 'CEIL',
            'effective_from' => now()->subHour(),
            'status' => 1,
        ]);
    }

    private function newReservation(string $requestId, int $estimatedCredits): CreditReservation
    {
        return $this->reservations->create($this->tenant, $this->product, null, [
            'request_id' => $requestId,
            'estimated_credits' => $estimatedCredits,
            'feature_code' => $this->featureCode,
        ]);
    }

    /**
     * @return array{event: UsageEvent, created: bool}
     */
    private function report(CreditReservation $reservation, int $seq, int $inputTokens, int $outputTokens): array
    {
        return $this->usage->report($this->product, $this->tenant, null, [
            'reservation_id' => $reservation->ulid,
            'request_id' => $reservation->request_id,
            'event_seq' => $seq,
            'feature_code' => $this->featureCode,
            'model_code' => 'deepseek-chat',
            'usage_status' => 'SUCCEEDED',
            'usage' => [
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ],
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
    ): \Illuminate\Testing\TestResponse {
        $body = json_encode($payload);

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
    ): \Illuminate\Testing\TestResponse {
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
