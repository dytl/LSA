<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Http\Request;
use Modules\Credits\Models\Wallet;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Enums\UsageEventStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\UsageEvent;
use Modules\Metering\Services\PricingService;
use Throwable;

/**
 * 待补扣管理：列出待补充预扣与待人工核查的 reservation。
 */
class PendingTopupController extends CatchController
{
    public function index(Request $request, PricingService $pricing): array
    {
        $limit = min(max((int) $request->input('limit', 50), 1), 200);

        $reservations = CreditReservation::query()
            ->whereIn('status', [
                ReservationStatus::AWAITING_TOPUP->value,
                ReservationStatus::REVIEW_REQUIRED->value,
            ])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $items = $reservations->map(function (CreditReservation $reservation) use ($pricing): array {
            $events = UsageEvent::query()
                ->where('reservation_id', $reservation->ulid)
                ->where('status', '!=', UsageEventStatus::REJECTED->value)
                ->orderBy('event_seq')
                ->get();

            $actual = null;
            try {
                $actual = (int) $pricing->trial($reservation->product_id, $events)['actual_credits'];
            } catch (Throwable) {
                $actual = null;
            }

            $wallet = Wallet::query()->where('ulid', $reservation->wallet_id)->first();

            return [
                'reservation_id' => $reservation->ulid,
                'reservation_no' => $reservation->reservation_no,
                'request_id' => $reservation->request_id,
                'tenant_id' => $reservation->tenant_id,
                'product_id' => $reservation->product_id,
                'status' => $reservation->status,
                'reserved_credits' => (int) $reservation->reserved_credits,
                'topup_total_credits' => (int) $reservation->topup_total_credits,
                'actual_credits' => $actual,
                'required_additional_credits' => $actual === null
                    ? null
                    : max(0, $actual - (int) $reservation->reserved_credits),
                'available_balance' => $wallet?->availableBalance() ?? 0,
                'expires_at' => $reservation->expires_at?->toIso8601String(),
                'updated_at' => $reservation->updated_at?->toIso8601String(),
            ];
        })->all();

        return ['items' => $items, 'count' => count($items)];
    }
}
