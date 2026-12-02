<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 产品 Webhook 回调配置。
 *
 * @property int $id
 * @property string $ulid
 * @property string $product_id
 * @property string $endpoint_url
 * @property string $signing_secret_encrypted
 * @property list<string> $event_types
 * @property int $status
 */
class WebhookEndpoint extends LsaModel
{
    protected $table = 'webhook_endpoints';

    protected $fillable = [
        'product_id',
        'endpoint_url',
        'signing_secret_encrypted',
        'event_types',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id', 'signing_secret_encrypted'];

    protected $casts = [
        'event_types' => 'array',
        'status' => 'integer',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'endpoint_id', 'ulid');
    }

    public function subscribesTo(string $eventType): bool
    {
        return is_array($this->event_types) && in_array($eventType, $this->event_types, true);
    }
}
