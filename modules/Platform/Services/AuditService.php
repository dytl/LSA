<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Modules\Platform\Models\AuditLog;
use Throwable;

/**
 * 后台操作审计。
 */
class AuditService
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function log(
        string $action,
        ?string $resourceType = null,
        ?string $resourceId = null,
        array $changes = [],
        ?string $tenantId = null,
        ?string $productId = null,
    ): AuditLog {
        $actorId = null;

        try {
            $id = auth('admin')->id();
            $actorId = $id === null ? null : (string) $id;
        } catch (Throwable) {
            $actorId = null;
        }

        return AuditLog::query()->create([
            'actor_type' => 'ADMIN',
            'actor_id' => $actorId,
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            'changes' => $changes === [] ? null : $changes,
            'created_at' => now(),
        ]);
    }
}
