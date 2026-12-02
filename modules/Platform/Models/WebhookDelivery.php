<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Webhook 投递记录。
 *
 * @property int $id
 * @property string $ulid
 * @property string $endpoint_id
 * @property string $event_id
 * @property string $delivery_no
 * @property array<string, mixed> $payload
 * @property int|null $response_code
 * @property string|null $response_body
 * @property string $status
 * @property int $retry_count
 * @property \Illuminate\Support\Carbon|null $next_retry_at
 * @property \Illuminate\Support\Carbon|null $delivered_at
 */
class WebhookDelivery extends LsaModel
{
    protected $table = 'webhook_deliveries';

    public $timestamps = false;

    protected $fillable = [
        'endpoint_id',
        'event_id',
        'delivery_no',
        'payload',
        'response_code',
        'response_body',
        'status',
        'retry_count',
        'next_retry_at',
        'delivered_at',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'payload' => 'array',
        'response_code' => 'integer',
        'retry_count' => 'integer',
        'next_retry_at' => 'datetime',
        'delivered_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id', 'ulid');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(OutboxEvent::class, 'event_id', 'ulid');
    }
}
