<?php

declare(strict_types=1);

namespace Modules\Tenants\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Products\Models\Product;

/**
 * 产品用户映射。
 *
 * @property int $id
 * @property string $ulid
 * @property string $product_id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $external_user_id
 * @property int $status
 */
class ProductUserMapping extends LsaModel
{
    protected $table = 'product_user_mappings';

    /**
     * 该表只有 created_at。
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'tenant_id',
        'user_id',
        'external_user_id',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ulid');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'ulid');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(LsaUser::class, 'user_id', 'ulid');
    }
}
