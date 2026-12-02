<?php

declare(strict_types=1);

namespace Modules\Tenants\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Products\Models\Product;

/**
 * 产品租户映射。
 *
 * @property int $id
 * @property string $ulid
 * @property string $tenant_id
 * @property string $product_id
 * @property string $external_tenant_id
 * @property string|null $external_tenant_code
 * @property int $status
 */
class ProductTenant extends LsaModel
{
    protected $table = 'product_tenants';

    /**
     * 该表只有 created_at。
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'product_id',
        'external_tenant_id',
        'external_tenant_code',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'ulid');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ulid');
    }
}
