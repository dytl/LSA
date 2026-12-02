<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 套餐价格（新增记录，不覆盖历史）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $plan_id
 * @property string $price_code
 * @property string $billing_cycle
 * @property int $amount_minor
 * @property string $currency
 * @property int $trial_days
 * @property int $status
 */
class PlanPrice extends LsaModel
{
    protected $table = 'plan_prices';

    public const UPDATED_AT = null;

    protected $fillable = [
        'plan_id',
        'price_code',
        'billing_cycle',
        'amount_minor',
        'currency',
        'trial_days',
        'effective_from',
        'effective_until',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'amount_minor' => 'integer',
        'trial_days' => 'integer',
        'status' => 'integer',
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'ulid');
    }
}
