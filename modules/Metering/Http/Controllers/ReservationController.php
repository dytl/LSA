<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Services\ReservationService;
use Modules\Platform\Services\AuditService;

/**
 * 预扣后台管理。
 */
class ReservationController extends CatchController
{
    public function __construct(
        private readonly ReservationService $service,
        private readonly AuditService $audit,
    ) {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return CreditReservation::query()
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('wallet_id'), fn ($query) => $query->where('wallet_id', $request->input('wallet_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('request_id'), fn ($query) => $query->where('request_id', 'like', '%' . $request->input('request_id') . '%'))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(CreditReservation $reservation): CreditReservation
    {
        return $reservation->load('allocations');
    }

    public function release(CreditReservation $reservation): CreditReservation
    {
        $released = $this->service->release($reservation);

        $this->audit->log('reservation.released', 'credit_reservation', $released->ulid, [
            'status' => $released->status,
            'reserved_credits' => (int) $released->reserved_credits,
        ], $released->tenant_id, $released->product_id);

        return $released;
    }

    /**
     * 超时扫描：标记待核查，不自动释放冻结积分。
     */
    public function expireScan(): array
    {
        return ['marked' => $this->service->markOverdueForReview()];
    }
}
