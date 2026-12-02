<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 套餐主表。
 *
 * @property int $id
 * @property string $ulid
 * @property string $plan_code
 * @property string $plan_name
 * @property string $billing_cycle
 * @property int $status
 */
class Plan extends LsaModel
{
    use SoftDeletes;

    protected $table = 'plans';

    protected $fillable = [
        'plan_code',
        'plan_name',
        'description',
        'plan_type',
        'billing_cycle',
        'status',
        'sort_order',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
        'sort_order' => 'integer',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(PlanProduct::class, 'plan_id', 'ulid');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PlanPrice::class, 'plan_id', 'ulid');
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class, 'plan_id', 'ulid');
    }

    public function creditGrants(): HasMany
    {
        return $this->hasMany(PlanCreditGrant::class, 'plan_id', 'ulid');
    }
}
