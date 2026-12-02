<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use App\Models\LsaModel;

/**
 * 后台操作审计日志。
 *
 * @property int $id
 * @property string $ulid
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property string|null $tenant_id
 * @property string|null $product_id
 * @property string $action
 * @property string|null $resource_type
 * @property string|null $resource_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $changes
 */
class AuditLog extends LsaModel
{
    protected $table = 'audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'actor_type',
        'actor_id',
        'tenant_id',
        'product_id',
        'action',
        'resource_type',
        'resource_id',
        'ip_address',
        'user_agent',
        'changes',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];
}
