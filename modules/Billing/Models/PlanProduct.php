<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Products\Models\Product;

/**
 * 套餐适用产品。
 *
 * @property int $id
 * @property string $ulid
 * @property string $plan_id
 * @property string $product_id
 */
class PlanProduct extends LsaModel
{
    protected $table = 'plan_products';

    public const UPDATED_AT = null;

    protected $fillable = ['plan_id', 'product_id'];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'ulid');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ulid');
    }
}
