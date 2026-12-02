<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 套餐权益关联。
 *
 * @property int $id
 * @property string $ulid
 * @property string $plan_id
 * @property string $entitlement_id
 * @property int $limit_value
 * @property string $limit_mode
 * @property string $period
 */
class PlanEntitlement extends LsaModel
{
    protected $table = 'plan_entitlements';

    public const UPDATED_AT = null;

    protected $fillable = [
        'plan_id',
        'entitlement_id',
        'limit_value',
        'limit_mode',
        'period',
        'config',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'limit_value' => 'integer',
        'config' => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'ulid');
    }

    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class, 'entitlement_id', 'ulid');
    }
}
