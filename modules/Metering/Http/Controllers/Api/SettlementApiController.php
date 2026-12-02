<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers\Api;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Credits\Models\Wallet;
use Modules\Metering\Models\Settlement;
use Modules\Metering\Services\ReservationService;
use Modules\Metering\Services\SettlementService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：统一结算与查询。
 */
class SettlementApiController
{
    public function settle(
        string $reservation,
        Request $request,
        ReservationService $reservations,
        SettlementService $settlements,
        IdentityService $identities,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
            'request_id' => ['required', 'string', 'max:100'],
            'final' => ['required', 'boolean'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;
        $model = $reservations->findForProduct($product, $reservation);

        if ($model->tenant_id !== $tenant->ulid) {
            throw ApiException::make(ApiErrorCode::RESERVATION_NOT_FOUND);
        }

        if ($model->request_id !== (string) $data['request_id']) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, 'request_id 与预扣记录不一致');
        }

        $settlement = $settlements->settle($model, (bool) $data['final']);

        return ApiResponse::success($this->present($settlement));
    }

    public function show(
        string $settlement,
        Request $request,
        SettlementService $settlements,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        return ApiResponse::success($this->present($settlements->findForProduct($product, $settlement)));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Settlement $settlement): array
    {
        $wallet = Wallet::query()->where('ulid', $settlement->wallet_id)->first();

        return [
            'settlement_id' => $settlement->ulid,
            'settlement_no' => $settlement->settlement_no,
            'reservation_id' => $settlement->reservation_id,
            'reserved_credits' => $settlement->total_reserved_credits,
            'actual_credits' => $settlement->actual_credits,
            'released_credits' => $settlement->released_credits,
            'model_cost_amount' => (string) $settlement->model_cost_amount,
            'currency' => $settlement->currency,
            'wallet' => [
                'total_balance' => $wallet?->total_balance ?? 0,
                'frozen_balance' => $wallet?->frozen_balance ?? 0,
                'available_balance' => $wallet?->availableBalance() ?? 0,
            ],
            'status' => $settlement->status,
            'settled_at' => $settlement->settled_at?->toIso8601String(),
        ];
    }
}
