<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * reservation 汇总结算主表（只追加）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $settlement_no
 * @property string $reservation_id
 * @property string $wallet_id
 * @property string $tenant_id
 * @property string $product_id
 * @property int $usage_event_count
 * @property int $total_reserved_credits
 * @property int $actual_credits
 * @property int $released_credits
 * @property string $model_cost_amount
 * @property string $currency
 * @property array<string, mixed>|null $calculation_snapshot
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $settled_at
 */
class Settlement extends LsaModel
{
    protected $table = 'settlements';

    public $timestamps = false;

    protected $fillable = [
        'settlement_no',
        'reservation_id',
        'wallet_id',
        'tenant_id',
        'product_id',
        'usage_event_count',
        'total_reserved_credits',
        'actual_credits',
        'released_credits',
        'model_cost_amount',
        'currency',
        'calculation_snapshot',
        'status',
        'idempotency_key',
        'settled_at',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id', 'idempotency_key'];

    protected $casts = [
        'usage_event_count' => 'integer',
        'total_reserved_credits' => 'integer',
        'actual_credits' => 'integer',
        'released_credits' => 'integer',
        'model_cost_amount' => 'decimal:10',
        'calculation_snapshot' => 'array',
        'settled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SettlementItem::class, 'settlement_id', 'ulid');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(CreditReservation::class, 'reservation_id', 'ulid');
    }
}
