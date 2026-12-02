<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Products\Models\Product;
use Modules\Tenants\Http\Requests\CreateUserMappingRequest;
use Modules\Tenants\Services\IdentityService;
use Modules\Tenants\Support\StatusLabel;

/**
 * 产品 API：产品用户映射（/api/v1/identity/user-mappings）。
 */
class UserMappingApiController
{
    public function store(CreateUserMappingRequest $request, IdentityService $service): JsonResponse
    {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validated();

        $result = $service->createOrResolveUserMapping($product, (string) $data['tenant_id'], $data);

        return ApiResponse::success([
            'mapping_id' => $result['mapping']->ulid,
            'user_id' => $result['user']->ulid,
            'tenant_id' => $result['mapping']->tenant_id,
            'external_user_id' => $result['mapping']->external_user_id,
            'status' => StatusLabel::of($result['mapping']->status),
            'created' => $result['created'],
        ]);
    }

    /**
     * 按产品外部用户 ID 查询映射，必须带有当前产品已映射的 tenant_id。
     */
    public function showByExternalId(string $externalUserId, Request $request, IdentityService $service): JsonResponse
    {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
        ]);

        $mapping = $service->findUserMapping($product, (string) $data['tenant_id'], $externalUserId);

        return ApiResponse::success([
            'mapping_id' => $mapping->ulid,
            'user_id' => $mapping->user_id,
            'tenant_id' => $mapping->tenant_id,
            'external_user_id' => $mapping->external_user_id,
            'status' => StatusLabel::of($mapping->status),
        ]);
    }
}
