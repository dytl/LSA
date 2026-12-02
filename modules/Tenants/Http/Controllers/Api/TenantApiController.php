<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Products\Models\Product;
use Modules\Tenants\Http\Requests\CreateTenantRequest;
use Modules\Tenants\Services\IdentityService;
use Modules\Tenants\Services\TenantProvisioningService;
use Modules\Tenants\Support\StatusLabel;

/**
 * 产品 API：租户开通与查询（/api/v1/tenants）。
 */
class TenantApiController
{
    public function store(CreateTenantRequest $request, TenantProvisioningService $service): JsonResponse
    {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $result = $service->createOrResolve($product, $request->validated());

        return ApiResponse::success([
            'tenant_id' => $result['tenant']->ulid,
            'external_tenant_id' => $result['mapping']->external_tenant_id,
            'product_id' => $product->ulid,
            'mapping_status' => StatusLabel::of($result['mapping']->status),
            'created' => $result['created'],
        ]);
    }

    public function showByExternalId(string $externalTenantId, Request $request, IdentityService $service): JsonResponse
    {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $mapping = $service->resolveTenantMapping($product, $externalTenantId);

        return ApiResponse::success([
            'tenant_id' => $mapping->tenant->ulid,
            'external_tenant_id' => $mapping->external_tenant_id,
            'tenant_name' => $mapping->tenant->tenant_name,
            'status' => StatusLabel::of($mapping->status),
        ]);
    }

    /**
     * 按 LSA 租户 ULID 查询详情，仅限当前产品已映射的租户。
     */
    public function show(string $tenant, Request $request, IdentityService $service): JsonResponse
    {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $mapping = $service->resolveTenantForProduct($product, $tenant);

        return ApiResponse::success([
            'tenant_id' => $mapping->tenant->ulid,
            'tenant_code' => $mapping->tenant->tenant_code,
            'tenant_name' => $mapping->tenant->tenant_name,
            'status' => StatusLabel::of($mapping->tenant->status),
        ]);
    }
}
