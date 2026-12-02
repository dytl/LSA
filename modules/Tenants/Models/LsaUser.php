<?php

declare(strict_types=1);

namespace Modules\Tenants\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * LSA 统一用户（复用改造后的 users 表）。
 *
 * 该用户不等同于产品内部用户，也不具备后台登录权限。
 *
 * @property int $id
 * @property string $ulid
 * @property string $username
 * @property string|null $display_name
 * @property string|null $email
 * @property string|null $phone
 * @property int $status
 */
class LsaUser extends LsaModel
{
    use SoftDeletes;

    protected $table = 'users';

    protected $fillable = [
        'username',
        'display_name',
        'email',
        'phone',
        'password',
        'status',
        'last_login_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id', 'password'];

    protected $casts = [
        'status' => 'integer',
        'last_login_at' => 'datetime',
    ];

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMember::class, 'user_id', 'ulid');
    }

    public function productMappings(): HasMany
    {
        return $this->hasMany(ProductUserMapping::class, 'user_id', 'ulid');
    }
}
