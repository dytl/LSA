<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 套餐积分发放规则（变更必须新增 version）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $plan_id
 * @property string $product_id
 * @property string $rule_code
 * @property int $version
 * @property int $credits
 */
class PlanCreditGrant extends LsaModel
{
    protected $table = 'plan_credit_grants';

    public const UPDATED_AT = null;

    protected $fillable = [
        'plan_id',
        'product_id',
        'rule_code',
        'version',
        'credits',
        'grant_timing',
        'validity_days',
        'grant_cycle',
        'effective_from',
        'effective_until',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'version' => 'integer',
        'credits' => 'integer',
        'validity_days' => 'integer',
        'status' => 'integer',
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'ulid');
    }
}
