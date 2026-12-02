<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers\Api;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Credits\Models\Wallet;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Services\ReservationService;
use Modules\Metering\Services\ReservationTopupService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：积分预扣。
 */
class ReservationApiController
{
    public function store(
        Request $request,
        IdentityService $identities,
        ReservationService $reservations,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
            'external_user_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'request_id' => ['required', 'string', 'max:100'],
            'feature_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'estimated_credits' => ['required', 'integer', 'min:1'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;

        $user = null;
        if (! empty($data['external_user_id'])) {
            $user = $identities->findUserMapping($product, $tenant->ulid, (string) $data['external_user_id'])->user;
        }

        $reservation = $reservations->create($tenant, $product, $user, [
            'request_id' => (string) $data['request_id'],
            'feature_code' => $data['feature_code'] ?? null,
            'estimated_credits' => (int) $data['estimated_credits'],
            'metadata' => $data['metadata'] ?? null,
            'external_user_id' => $data['external_user_id'] ?? null,
            'idempotency_key' => $request->header('Idempotency-Key'),
        ]);

        $wallet = Wallet::query()->where('ulid', $reservation->wallet_id)->first();

        return ApiResponse::success([
            'reservation_id' => $reservation->ulid,
            'reservation_no' => $reservation->reservation_no,
            'request_id' => $reservation->request_id,
            'reserved_credits' => $reservation->reserved_credits,
            'available_balance' => $wallet?->availableBalance() ?? 0,
            'status' => $reservation->status,
            'expires_at' => $reservation->expires_at?->toIso8601String(),
        ], 'success', $reservation->wasRecentlyCreated ? 201 : 200);
    }

    public function show(
        string $reservation,
        Request $request,
        ReservationService $reservations,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $model = $reservations->findForProduct($product, $reservation);

        return ApiResponse::success($this->present($model));
    }

    public function release(
        string $reservation,
        Request $request,
        ReservationService $reservations,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $model = $reservations->findForProduct($product, $reservation);

        $releasedModel = $reservations->release($model);
        $wallet = Wallet::query()->where('ulid', $releasedModel->wallet_id)->first();

        return ApiResponse::success([
            ...$this->present($releasedModel),
            'released_credits' => $releasedModel->allocations->sum('released_credits'),
            'available_balance' => $wallet?->availableBalance() ?? 0,
        ]);
    }

    public function topUp(
        string $reservation,
        Request $request,
        ReservationService $reservations,
        ReservationTopupService $topups,
        IdentityService $identities,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
            'request_id' => ['required', 'string', 'max:100'],
            'additional_credits' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;
        $model = $reservations->findForProduct($product, $reservation);

        if ($model->tenant_id !== $tenant->ulid) {
            throw ApiException::make(ApiErrorCode::RESERVATION_NOT_FOUND);
        }

        if ($model->request_id !== (string) $data['request_id']) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, 'request_id 与预扣记录不一致');
        }

        $additional = (int) $data['additional_credits'];

        $updated = $topups->topUp($model, [
            'additional_credits' => $additional,
            'idempotency_key' => $request->header('Idempotency-Key'),
            'reason' => $data['reason'] ?? null,
        ]);

        $wallet = Wallet::query()->where('ulid', $updated->wallet_id)->first();

        return ApiResponse::success([
            'reservation_id' => $updated->ulid,
            'previous_reserved_credits' => max(0, (int) $updated->reserved_credits - $additional),
            'additional_reserved_credits' => $additional,
            'reserved_credits' => $updated->reserved_credits,
            'available_balance' => $wallet?->availableBalance() ?? 0,
            'status' => $updated->status,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CreditReservation $reservation): array
    {
        return [
            'reservation_id' => $reservation->ulid,
            'request_id' => $reservation->request_id,
            'reserved_credits' => $reservation->reserved_credits,
            'status' => $reservation->status,
            'settled_at' => $reservation->settled_at?->toIso8601String(),
        ];
    }
}
