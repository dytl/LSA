<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Metering\Models\Settlement;

/**
 * 结算记录后台查询。
 */
class SettlementController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Settlement::query()
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('reservation_id'), fn ($query) => $query->where('reservation_id', $request->input('reservation_id')))
            ->when($request->filled('settlement_no'), fn ($query) => $query->where('settlement_no', 'like', '%' . $request->input('settlement_no') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(Settlement $settlement): Settlement
    {
        return $settlement->load('items', 'reservation');
    }
}
