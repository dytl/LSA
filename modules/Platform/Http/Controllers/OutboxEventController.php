<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Platform\Models\OutboxEvent;

/**
 * Outbox 事件查询。
 */
class OutboxEventController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return OutboxEvent::query()
            ->when($request->filled('event_type'), fn ($query) => $query->where('event_type', $request->input('event_type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('aggregate_id'), fn ($query) => $query->where('aggregate_id', $request->input('aggregate_id')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(OutboxEvent $outboxEvent): OutboxEvent
    {
        return $outboxEvent;
    }
}
