<?php

declare(strict_types=1);

namespace Modules\Credits\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\WalletService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：钱包与积分批次。
 */
class WalletApiController
{
    public function show(
        string $tenant,
        Request $request,
        IdentityService $identities,
        WalletService $wallets,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $tenantModel = $identities->resolveTenantForProduct($product, $tenant)->tenant;
        $wallet = $wallets->ensure($tenantModel, $product);

        return ApiResponse::success($this->present($wallet));
    }

    public function lots(
        string $tenant,
        Request $request,
        IdentityService $identities,
        WalletService $wallets,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $tenantModel = $identities->resolveTenantForProduct($product, $tenant)->tenant;
        $wallet = $wallets->find($tenantModel, $product);

        if ($wallet === null) {
            return ApiResponse::success(['items' => [], 'page' => 1, 'per_page' => 20, 'total' => 0]);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $sourceType = $this->normalizeSourceType($request->input('source_type'));

        $lots = CreditLot::query()
            ->where('wallet_id', $wallet->ulid)
            ->when($sourceType !== null, fn ($query) => $query->where('source_type', $sourceType))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('expires_before'), fn ($query) => $query->whereNotNull('expires_at')->where('expires_at', '<=', $request->input('expires_before')))
            ->orderByRaw('expires_at IS NULL, expires_at ASC, id ASC')
            ->paginate($perPage);

        return ApiResponse::success([
            'items' => $lots->getCollection()->map(fn (CreditLot $lot): array => $this->presentLot($lot))->values()->all(),
            'page' => $lots->currentPage(),
            'per_page' => $lots->perPage(),
            'total' => $lots->total(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Wallet $wallet): array
    {
        return [
            'wallet_id' => $wallet->ulid,
            'tenant_id' => $wallet->tenant_id,
            'product_id' => $wallet->product_id,
            'total_balance' => $wallet->total_balance,
            'frozen_balance' => $wallet->frozen_balance,
            'available_balance' => $wallet->availableBalance(),
            'status' => $wallet->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentLot(CreditLot $lot): array
    {
        $sourceType = $lot->source_type === CreditSourceType::RECHARGE->value
            ? 'PURCHASED'
            : $lot->source_type;

        return [
            'lot_id' => $lot->ulid,
            'source_type' => $sourceType,
            'granted_credits' => $lot->granted_credits,
            'remaining_credits' => $lot->remaining_credits,
            'frozen_credits' => $lot->frozen_credits,
            'effective_at' => $lot->effective_at?->toIso8601String(),
            'expires_at' => $lot->expires_at?->toIso8601String(),
            'status' => $lot->status,
            'source_reference' => $lot->metadata['source_reference'] ?? null,
        ];
    }

    private function normalizeSourceType(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return $value === 'PURCHASED' ? CreditSourceType::RECHARGE->value : $value;
    }
}
