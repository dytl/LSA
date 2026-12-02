<?php

declare(strict_types=1);

namespace Modules\Credits\Models;

use App\Models\LsaModel;

/**
 * 积分账户分组（V1 仅 PRODUCT 范围）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $tenant_id
 * @property string $group_code
 * @property string $scope_type
 * @property string $scope_product_id
 */
class WalletGroup extends LsaModel
{
    protected $table = 'wallet_groups';

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'group_code',
        'scope_type',
        'scope_product_id',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = ['status' => 'integer'];
}
