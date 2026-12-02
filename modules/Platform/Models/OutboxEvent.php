<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use App\Models\LsaModel;

/**
 * 可靠消息事件（与业务数据同事务写入）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $event_type
 * @property string $aggregate_type
 * @property string $aggregate_id
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $retry_count
 * @property \Illuminate\Support\Carbon|null $next_retry_at
 * @property \Illuminate\Support\Carbon|null $published_at
 */
class OutboxEvent extends LsaModel
{
    protected $table = 'outbox_events';

    public $timestamps = false;

    protected $fillable = [
        'event_type',
        'aggregate_type',
        'aggregate_id',
        'payload',
        'status',
        'retry_count',
        'next_retry_at',
        'published_at',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'payload' => 'array',
        'retry_count' => 'integer',
        'next_retry_at' => 'datetime',
        'published_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function productId(): ?string
    {
        return isset($this->payload['product_id']) ? (string) $this->payload['product_id'] : null;
    }

    public function tenantId(): ?string
    {
        return isset($this->payload['tenant_id']) ? (string) $this->payload['tenant_id'] : null;
    }
}
