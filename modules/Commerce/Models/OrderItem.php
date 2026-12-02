<?php

declare(strict_types=1);

namespace Modules\Commerce\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 订单明细（保存商品与价格快照）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $order_id
 * @property string $item_type
 * @property string $item_id
 * @property string $item_code
 * @property string $item_name
 * @property int $quantity
 * @property int $unit_price_minor
 * @property int $amount_minor
 * @property array<string, mixed>|null $snapshot
 */
class OrderItem extends LsaModel
{
    protected $table = 'order_items';

    public const UPDATED_AT = null;

    protected $fillable = [
        'order_id',
        'item_type',
        'item_id',
        'item_code',
        'item_name',
        'quantity',
        'unit_price_minor',
        'amount_minor',
        'snapshot',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'amount_minor' => 'integer',
        'snapshot' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'ulid');
    }
}
