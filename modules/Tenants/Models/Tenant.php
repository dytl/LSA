<?php

declare(strict_types=1);

namespace Modules\Tenants\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * LSA 商业化租户。
 *
 * @property int $id
 * @property string $ulid
 * @property string $tenant_code
 * @property string $tenant_name
 * @property string|null $tenant_type
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property int $status
 */
class Tenant extends LsaModel
{
    use SoftDeletes;

    protected $table = 'tenants';

    protected $fillable = [
        'tenant_code',
        'tenant_name',
        'tenant_type',
        'contact_name',
        'contact_phone',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
    ];

    public function members(): HasMany
    {
        return $this->hasMany(TenantMember::class, 'tenant_id', 'ulid');
    }

    public function productTenants(): HasMany
    {
        return $this->hasMany(ProductTenant::class, 'tenant_id', 'ulid');
    }
}
