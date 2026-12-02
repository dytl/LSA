<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 产品订阅。
 *
 * @property int $id
 * @property string $ulid
 * @property string $subscription_no
 * @property string $tenant_id
 * @property string $product_id
 * @property string $plan_id
 * @property string|null $plan_price_id
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $current_period_start
 * @property \Illuminate\Support\Carbon|null $current_period_end
 * @property array<string, mixed>|null $plan_snapshot
 */
class Subscription extends LsaModel
{
    protected $table = 'subscriptions';

    protected $fillable = [
        'subscription_no',
        'tenant_id',
        'product_id',
        'plan_id',
        'plan_price_id',
        'status',
        'starts_at',
        'current_period_start',
        'current_period_end',
        'trial_ends_at',
        'canceled_at',
        'auto_renew',
        'plan_snapshot',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'auto_renew' => 'integer',
        'starts_at' => 'datetime',
        'current_period_start' => 'datetime',
        'current_period_end' => 'datetime',
        'trial_ends_at' => 'datetime',
        'canceled_at' => 'datetime',
        'plan_snapshot' => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'ulid');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'ulid');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ulid');
    }

    public function entitlementSnapshots(): HasMany
    {
        return $this->hasMany(SubscriptionEntitlement::class, 'subscription_id', 'ulid');
    }
}
