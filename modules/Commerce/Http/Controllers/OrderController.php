<?php

declare(strict_types=1);

namespace Modules\Commerce\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Commerce\Models\Order;

/**
 * 订单后台查询。
 */
class OrderController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Order::query()
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('order_type'), fn ($query) => $query->where('order_type', $request->input('order_type')))
            ->when($request->filled('order_no'), fn ($query) => $query->where('order_no', 'like', '%' . $request->input('order_no') . '%'))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(Order $order): Order
    {
        return $order->load('items', 'payments', 'refunds');
    }
}
