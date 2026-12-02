<?php

declare(strict_types=1);

namespace Modules\Billing\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 权益定义。
 *
 * @property int $id
 * @property string $ulid
 * @property string $entitlement_code
 * @property string $entitlement_name
 * @property string $entitlement_type
 * @property string|null $unit
 * @property int $status
 */
class Entitlement extends LsaModel
{
    use SoftDeletes;

    protected $table = 'entitlements';

    protected $fillable = [
        'entitlement_code',
        'entitlement_name',
        'entitlement_type',
        'unit',
        'description',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
    ];
}
