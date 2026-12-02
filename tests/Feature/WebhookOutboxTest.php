<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\CreditService;
use Modules\Platform\Enums\DeliveryStatus;
use Modules\Platform\Enums\OutboxStatus;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Http\Controllers\WebhookEndpointController;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Models\OutboxEvent;
use Modules\Platform\Models\WebhookDelivery;
use Modules\Platform\Models\WebhookEndpoint;
use Modules\Platform\Services\OutboxService;
use Modules\Platform\Services\StatisticsService;
use Modules\Platform\Services\WebhookDispatcher;
use Modules\Platform\Services\WebhookSigner;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;
use RuntimeException;
use Tests\TestCase;

class WebhookOutboxTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Tenant $tenant;

    private WebhookSigner $signer;

    private OutboxService $outbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::query()->create([
            'product_code' => 'webhook_product',
            'product_name' => 'Webhook 测试产品',
            'status' => 1,
        ]);

        $this->tenant = Tenant::query()->create([
            'tenant_code' => 'tenant_webhook',
            'tenant_name' => 'Webhook 测试租户',
            'status' => 1,
        ]);

        $this->signer = app(WebhookSigner::class);
        $this->outbox = app(OutboxService::class);
    }

    public function test_credit_grant_writes_wallet_credited_event(): void
    {
        app(CreditService::class)->grant($this->tenant, $this->product, 120, CreditSourceType::GIFT);

        $event = OutboxEvent::query()->sole();

        $this->assertSame(WebhookEventType::WALLET_CREDITED->value, $event->event_type);
        $this->assertSame(OutboxStatus::PENDING->value, $event->status);
        $this->assertSame($this->product->ulid, $event->productId());
        $this->assertSame($this->tenant->ulid, $event->tenantId());
        $this->assertSame(120, $event->payload['data']['credits']);
    }

    public function test_outbox_event_rolls_back_with_business_transaction(): void
    {
        try {
            DB::transaction(function (): void {
                app(CreditService::class)->grant($this->tenant, $this->product, 50, CreditSourceType::GIFT);

                throw new RuntimeException('模拟业务事务失败');
            });
        } catch (RuntimeException) {
            // 预期回滚
        }

        $this->assertSame(0, CreditLot::query()->count());
        $this->assertSame(0, OutboxEvent::query()->count());
    }

    public function test_event_without_endpoint_is_marked_sent(): void
    {
        $event = $this->recordEvent();

        app(WebhookDispatcher::class)->dispatchPending();

        $event->refresh();

        $this->assertSame(OutboxStatus::SENT->value, $event->status);
        $this->assertNotNull($event->published_at);
        $this->assertSame(0, WebhookDelivery::query()->count());
    }

    public function test_dispatch_sends_signed_payload_and_marks_success(): void
    {
        Http::fake(['*' => Http::response('OK', 200)]);

        $secret = $this->signer->generateSecret();
        $endpoint = $this->createEndpoint($secret);
        $event = $this->recordEvent();

        app(WebhookDispatcher::class)->dispatchPending();

        Http::assertSent(function (ClientRequest $request) use ($secret, $event, $endpoint): bool {
            $timestamp = $request->header('X-LSA-Timestamp')[0] ?? '';
            $signature = $request->header('X-LSA-Signature')[0] ?? '';

            return $request->url() === $endpoint->endpoint_url
                && ($request->header('X-LSA-Event-Id')[0] ?? '') === $event->ulid
                && $signature === $this->signer->sign($secret, $timestamp, $request->body())
                && json_decode($request->body(), true)['event_type'] === WebhookEventType::WALLET_CREDITED->value;
        });

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame(DeliveryStatus::SUCCEEDED->value, $delivery->status);
        $this->assertSame(200, $delivery->response_code);
        $this->assertNotNull($delivery->delivered_at);

        $this->assertSame(OutboxStatus::SENT->value, $event->refresh()->status);
    }

    public function test_failed_delivery_keeps_business_data_and_schedules_retry(): void
    {
        Http::fake(['*' => Http::response('server error', 500)]);

        app(CreditService::class)->grant($this->tenant, $this->product, 100, CreditSourceType::GIFT);
        $event = OutboxEvent::query()->sole();

        $this->createEndpoint($this->signer->generateSecret());

        app(WebhookDispatcher::class)->dispatchPending();

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame(DeliveryStatus::FAILED->value, $delivery->status);
        $this->assertSame(1, $delivery->retry_count);
        $this->assertNotNull($delivery->next_retry_at);

        $event->refresh();
        $this->assertSame(OutboxStatus::FAILED->value, $event->status);
        $this->assertNotNull($event->next_retry_at);

        // 投递失败不影响已完成的账务数据。
        $wallet = Wallet::query()->where('tenant_id', $this->tenant->ulid)->sole();
        $this->assertSame(100, $wallet->total_balance);
        $this->assertSame(1, CreditLot::query()->count());
    }

    public function test_delivery_is_idempotent_for_same_endpoint_and_event(): void
    {
        Http::fake(['*' => Http::response('server error', 500)]);

        $this->createEndpoint($this->signer->generateSecret());
        $this->recordEvent();

        $dispatcher = app(WebhookDispatcher::class);
        $dispatcher->dispatchPending();
        $dispatcher->dispatchPending();

        $this->assertSame(1, WebhookDelivery::query()->count());
        Http::assertSentCount(1);
    }

    public function test_manual_retry_resets_delivery_and_outbox(): void
    {
        $shouldFail = true;
        Http::fake(function () use (&$shouldFail) {
            return $shouldFail
                ? Http::response('server error', 500)
                : Http::response('OK', 200);
        });

        $this->createEndpoint($this->signer->generateSecret());
        $event = $this->recordEvent();

        $dispatcher = app(WebhookDispatcher::class);
        $dispatcher->dispatchPending();

        $delivery = WebhookDelivery::query()->sole();
        $this->assertSame(DeliveryStatus::FAILED->value, $delivery->status);

        $dispatcher->retry($delivery);

        $this->assertSame(DeliveryStatus::PENDING->value, $delivery->refresh()->status);
        $this->assertSame(OutboxStatus::PENDING->value, $event->refresh()->status);

        $shouldFail = false;
        $dispatcher->dispatchPending();

        $this->assertSame(DeliveryStatus::SUCCEEDED->value, $delivery->refresh()->status);
        $this->assertSame(OutboxStatus::SENT->value, $event->refresh()->status);
    }

    public function test_webhook_endpoint_creation_is_audited(): void
    {
        $controller = app(WebhookEndpointController::class);
        $request = Request::create('/api/webhook-endpoints', 'POST', [
            'product_id' => $this->product->ulid,
            'endpoint_url' => 'https://example.com/lsa/webhook',
            'event_types' => [WebhookEventType::ORDER_PAID->value],
        ]);

        $result = $controller->store($request);

        $this->assertArrayHasKey('secret', $result);
        $this->assertSame(64, strlen((string) $result['secret']));
        $this->assertSame(1, WebhookEndpoint::query()->count());

        $log = AuditLog::query()->sole();
        $this->assertSame('webhook.endpoint.created', $log->action);
        $this->assertSame($this->product->ulid, $log->product_id);
        $this->assertSame('ADMIN', $log->actor_type);
    }

    public function test_statistics_overview_reflects_ledger_data(): void
    {
        app(CreditService::class)->grant($this->tenant, $this->product, 300, CreditSourceType::GIFT);

        $overview = app(StatisticsService::class)->overview();

        $this->assertSame(300, $overview['wallets']['total_balance']);
        $this->assertSame(300, $overview['wallets']['available_balance']);
        $this->assertSame(300, $overview['credits']['today_granted']);
        $this->assertArrayHasKey('webhooks', $overview);
    }

    private function recordEvent(): OutboxEvent
    {
        return $this->outbox->record(
            WebhookEventType::WALLET_CREDITED->value,
            'credit_lot',
            (string) str()->ulid(),
            $this->product->ulid,
            $this->tenant->ulid,
            ['credits' => 10, 'wallet_id' => null],
        );
    }

    private function createEndpoint(string $secret): WebhookEndpoint
    {
        return WebhookEndpoint::query()->create([
            'product_id' => $this->product->ulid,
            'endpoint_url' => 'https://example.com/lsa/webhook',
            'signing_secret_encrypted' => $this->signer->encrypt($secret),
            'event_types' => [WebhookEventType::WALLET_CREDITED->value],
            'status' => 1,
        ]);
    }
}
