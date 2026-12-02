<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Metering\Models\UsageEvent;

/**
 * 用量事件后台查询。
 */
class UsageEventController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return UsageEvent::query()
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('reservation_id'), fn ($query) => $query->where('reservation_id', $request->input('reservation_id')))
            ->when($request->filled('model_code'), fn ($query) => $query->where('model_code_snapshot', 'like', '%' . $request->input('model_code') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(UsageEvent $event): UsageEvent
    {
        return $event->load('reservation', 'settlementItem');
    }
}
