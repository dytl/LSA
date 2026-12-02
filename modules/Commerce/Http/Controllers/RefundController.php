<?php

declare(strict_types=1);

namespace Modules\Commerce\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\Refund;
use Modules\Commerce\Services\RefundService;
use Modules\Platform\Services\AuditService;

/**
 * 退款后台查询与发起。
 */
class RefundController extends CatchController
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Refund::query()
            ->when($request->filled('order_id'), fn ($query) => $query->where('order_id', $request->input('order_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('refund_no'), fn ($query) => $query->where('refund_no', 'like', '%' . $request->input('refund_no') . '%'))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(Refund $refund): Refund
    {
        return $refund->load('order', 'payment');
    }

    public function store(Request $request, RefundService $refunds): Refund
    {
        $data = $request->validate([
            'order_id' => ['required', 'string', 'size:26', 'exists:orders,ulid'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        $order = Order::query()->where('ulid', $data['order_id'])->firstOrFail();

        $operatorId = auth('admin')->id();

        $refund = $refunds->refund(
            $order,
            (int) $data['amount_minor'],
            $data['reason'] ?? null,
            $data['idempotency_key'] ?? null,
            'ADMIN',
            $operatorId === null ? null : (string) $operatorId,
        );

        $this->audit->log('refund.created', 'refund', $refund->ulid, [
            'order_id' => $order->ulid,
            'amount_minor' => (int) $data['amount_minor'],
            'status' => $refund->status,
        ]);

        return $refund;
    }
}
