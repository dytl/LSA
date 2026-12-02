<?php

declare(strict_types=1);

namespace Modules\Commerce\Models;

use App\Models\LsaModel;

/**
 * 充值积分商品。
 *
 * @property int $id
 * @property string $ulid
 * @property string $product_id
 * @property string $package_code
 * @property string $package_name
 * @property int $credits
 * @property int $price_minor
 * @property string $currency
 * @property int|null $validity_days
 * @property int $status
 */
class CreditPackage extends LsaModel
{
    protected $table = 'credit_packages';

    protected $fillable = [
        'product_id',
        'package_code',
        'package_name',
        'credits',
        'price_minor',
        'currency',
        'validity_days',
        'effective_from',
        'effective_until',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'credits' => 'integer',
        'price_minor' => 'integer',
        'validity_days' => 'integer',
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
        'status' => 'integer',
    ];
}
