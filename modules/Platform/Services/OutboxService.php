<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Modules\Platform\Enums\OutboxStatus;
use Modules\Platform\Models\OutboxEvent;

/**
 * Outbox 事件写入。
 *
 * 必须在业务数据库事务内调用，保证业务数据与事件同生共死。
 */
class OutboxService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function record(
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        string $productId,
        ?string $tenantId,
        array $data,
    ): OutboxEvent {
        return OutboxEvent::query()->create([
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => [
                'product_id' => $productId,
                'tenant_id' => $tenantId,
                'data' => $data,
            ],
            'status' => OutboxStatus::PENDING->value,
            'retry_count' => 0,
            'next_retry_at' => now(),
            'created_at' => now(),
        ]);
    }
}
