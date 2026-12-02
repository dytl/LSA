<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 订阅权益快照。
 *
 * @property int $id
 * @property string $ulid
 * @property string $subscription_id
 * @property string $entitlement_id
 * @property string $entitlement_code
 * @property string $entitlement_type
 * @property int $limit_value
 * @property string $limit_mode
 * @property string $period
 */
class SubscriptionEntitlement extends LsaModel
{
    protected $table = 'subscription_entitlements';

    public const UPDATED_AT = null;

    protected $fillable = [
        'subscription_id',
        'entitlement_id',
        'entitlement_code',
        'entitlement_type',
        'limit_value',
        'limit_mode',
        'period',
        'config_snapshot',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'limit_value' => 'integer',
        'config_snapshot' => 'array',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id', 'ulid');
    }
}
