<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Http\Requests\CheckEntitlementRequest;
use Modules\Billing\Services\EntitlementService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：权益读取与检查。
 */
class EntitlementApiController
{
    public function index(
        string $tenant,
        Request $request,
        IdentityService $identities,
        EntitlementService $entitlements,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $tenantModel = $identities->resolveTenantForProduct($product, $tenant)->tenant;

        return ApiResponse::success($entitlements->current($product, $tenantModel));
    }

    public function check(
        CheckEntitlementRequest $request,
        IdentityService $identities,
        EntitlementService $entitlements,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validated();
        $tenantModel = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;

        return ApiResponse::success($entitlements->check(
            $product,
            $tenantModel,
            (string) $data['entitlement_code'],
            (int) ($data['quantity'] ?? 1),
        ));
    }
}
