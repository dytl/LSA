<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Platform\Models\AuditLog;

/**
 * 后台操作审计查询。
 */
class AuditLogController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return AuditLog::query()
            ->when($request->filled('actor_type'), fn ($query) => $query->where('actor_type', $request->input('actor_type')))
            ->when($request->filled('actor_id'), fn ($query) => $query->where('actor_id', $request->input('actor_id')))
            ->when($request->filled('action'), fn ($query) => $query->where('action', 'like', '%' . $request->input('action') . '%'))
            ->when($request->filled('resource_type'), fn ($query) => $query->where('resource_type', $request->input('resource_type')))
            ->when($request->filled('resource_id'), fn ($query) => $query->where('resource_id', $request->input('resource_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('start_at'), fn ($query) => $query->where('created_at', '>=', $request->input('start_at')))
            ->when($request->filled('end_at'), fn ($query) => $query->where('created_at', '<=', $request->input('end_at')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(AuditLog $auditLog): AuditLog
    {
        return $auditLog;
    }
}
