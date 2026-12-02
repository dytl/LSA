<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Modules\Platform\Enums\DeliveryStatus;
use Modules\Platform\Enums\OutboxStatus;
use Modules\Platform\Models\OutboxEvent;
use Modules\Platform\Models\WebhookDelivery;
use Modules\Platform\Models\WebhookEndpoint;
use Throwable;

/**
 * Webhook 投递与重试。
 *
 * 业务事务只写 Outbox；本类由定时任务/命令异步执行，失败不影响已完成的账务。
 */
class WebhookDispatcher
{
    public function __construct(private readonly WebhookSigner $signer)
    {
    }

    public function dispatchPending(int $limit = 100): int
    {
        $events = OutboxEvent::query()
            ->whereIn('status', [OutboxStatus::PENDING->value, OutboxStatus::FAILED->value])
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($events as $event) {
            $this->dispatch($event);
        }

        return $events->count();
    }

    public function dispatch(OutboxEvent $event): void
    {
        if ($event->status === OutboxStatus::SENT->value) {
            return;
        }

        $payload = $this->payload($event);
        $endpoints = $this->endpointsFor($event);

        if ($endpoints->isEmpty()) {
            $this->markSent($event);

            return;
        }

        $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $maxAttempts = (int) config('lsa.webhooks.max_attempts', 5);
        $timeout = (int) config('lsa.webhooks.timeout_seconds', 10);

        $hasRetry = false;
        $nextRetryAt = null;

        foreach ($endpoints as $endpoint) {
            $delivery = WebhookDelivery::query()->firstOrCreate(
                [
                    'endpoint_id' => $endpoint->ulid,
                    'event_id' => $event->ulid,
                ],
                [
                    'delivery_no' => 'WHK' . strtoupper(bin2hex(random_bytes(9))),
                    'payload' => $payload,
                    'status' => DeliveryStatus::PENDING->value,
                    'retry_count' => 0,
                    'next_retry_at' => now(),
                    'created_at' => now(),
                ],
            );

            if ($delivery->status === DeliveryStatus::SUCCEEDED->value) {
                continue;
            }

            if ($delivery->status === DeliveryStatus::FAILED->value && $delivery->next_retry_at === null) {
                continue;
            }

            if ($delivery->next_retry_at !== null && $delivery->next_retry_at->isFuture()) {
                $hasRetry = true;
                $nextRetryAt = $this->earliest($nextRetryAt, $delivery->next_retry_at);

                continue;
            }

            if ($delivery->retry_count >= $maxAttempts) {
                $delivery->forceFill([
                    'status' => DeliveryStatus::FAILED->value,
                    'next_retry_at' => null,
                ])->save();

                continue;
            }

            $timestamp = (string) time();
            $secret = $this->signer->decrypt($endpoint->signing_secret_encrypted);

            try {
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'X-LSA-Event-Id' => $event->ulid,
                        'X-LSA-Timestamp' => $timestamp,
                        'X-LSA-Signature' => $this->signer->sign($secret, $timestamp, $body),
                        'Content-Type' => 'application/json',
                        'User-Agent' => 'LSA-Webhook/1.0',
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint->endpoint_url);
            } catch (Throwable $e) {
                $this->markDeliveryFailure($delivery, $maxAttempts, $e->getMessage());
                $hasRetry = $delivery->next_retry_at !== null;
                $nextRetryAt = $this->earliest($nextRetryAt, $delivery->next_retry_at);

                continue;
            }

            $delivery->response_code = $response->status();
            $delivery->response_body = mb_substr((string) $response->body(), 0, 2000);
            $delivery->retry_count = $delivery->retry_count + 1;

            if ($response->successful()) {
                $delivery->forceFill([
                    'status' => DeliveryStatus::SUCCEEDED->value,
                    'delivered_at' => now(),
                    'next_retry_at' => null,
                ])->save();

                continue;
            }

            $this->scheduleRetry($delivery, $maxAttempts);
            $hasRetry = $delivery->next_retry_at !== null;
            $nextRetryAt = $this->earliest($nextRetryAt, $delivery->next_retry_at);
        }

        if ($hasRetry) {
            $event->forceFill([
                'status' => OutboxStatus::FAILED->value,
                'retry_count' => $event->retry_count + 1,
                'next_retry_at' => $nextRetryAt ?? now()->addMinute(),
            ])->save();

            return;
        }

        $this->markSent($event);
    }

    /**
     * 人工重试：重置投递并让 Outbox 重新进入待投递队列。
     */
    public function retry(WebhookDelivery $delivery): void
    {
        $delivery->forceFill([
            'status' => DeliveryStatus::PENDING->value,
            'retry_count' => 0,
            'next_retry_at' => now(),
            'response_code' => null,
            'response_body' => null,
        ])->save();

        OutboxEvent::query()
            ->where('ulid', $delivery->event_id)
            ->update([
                'status' => OutboxStatus::PENDING->value,
                'retry_count' => 0,
                'next_retry_at' => now(),
                'published_at' => null,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(OutboxEvent $event): array
    {
        return [
            'event_id' => $event->ulid,
            'event_type' => $event->event_type,
            'created_at' => $event->created_at?->toIso8601String(),
            'product_id' => $event->productId(),
            'tenant_id' => $event->tenantId(),
            'data' => $event->payload['data'] ?? [],
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, WebhookEndpoint>
     */
    private function endpointsFor(OutboxEvent $event): \Illuminate\Support\Collection
    {
        $productId = $event->productId();

        if ($productId === null) {
            return collect();
        }

        return WebhookEndpoint::query()
            ->where('product_id', $productId)
            ->where('status', 1)
            ->get()
            ->filter(static fn (WebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($event->event_type))
            ->values();
    }

    private function markDeliveryFailure(WebhookDelivery $delivery, int $maxAttempts, string $message): void
    {
        $delivery->response_body = mb_substr($message, 0, 2000);
        $delivery->retry_count = $delivery->retry_count + 1;

        $this->scheduleRetry($delivery, $maxAttempts);
    }

    private function scheduleRetry(WebhookDelivery $delivery, int $maxAttempts): void
    {
        if ($delivery->retry_count >= $maxAttempts) {
            $delivery->forceFill([
                'status' => DeliveryStatus::FAILED->value,
                'next_retry_at' => null,
            ])->save();

            return;
        }

        $delaySeconds = (int) (60 * (2 ** max(0, $delivery->retry_count - 1)));

        $delivery->forceFill([
            'status' => DeliveryStatus::FAILED->value,
            'next_retry_at' => now()->addSeconds(min($delaySeconds, 3600)),
        ])->save();
    }

    private function markSent(OutboxEvent $event): void
    {
        $event->forceFill([
            'status' => OutboxStatus::SENT->value,
            'published_at' => now(),
            'next_retry_at' => null,
        ])->save();
    }

    private function earliest(?Carbon $current, ?Carbon $candidate): ?Carbon
    {
        if ($candidate === null) {
            return $current;
        }

        return $current === null || $candidate->lessThan($current) ? $candidate : $current;
    }
}
