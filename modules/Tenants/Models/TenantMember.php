<?php

declare(strict_types=1);

namespace Modules\Tenants\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 租户成员关系。
 *
 * @property int $id
 * @property string $ulid
 * @property string $tenant_id
 * @property string $user_id
 * @property string $role
 * @property int $status
 */
class TenantMember extends LsaModel
{
    protected $table = 'tenant_members';

    /**
     * 该表只有 created_at。
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'role',
        'status',
        'joined_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
        'joined_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'ulid');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(LsaUser::class, 'user_id', 'ulid');
    }
}
