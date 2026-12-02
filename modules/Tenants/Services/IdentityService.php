<?php

declare(strict_types=1);

namespace Modules\Tenants\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Catch\Enums\Status;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\LsaUser;
use Modules\Tenants\Models\ProductTenant;
use Modules\Tenants\Models\ProductUserMapping;
use Modules\Tenants\Models\Tenant;

/**
 * 产品身份解析与租户隔离校验。
 *
 * 所有租户/用户都必须通过“当前认证产品 + 映射表”解析，
 * 不接受客户端直接传入的 LSA 主键作为授权依据。
 */
class IdentityService
{
    /**
     * 按产品外部租户编号解析映射。
     */
    public function resolveTenantMapping(Product $product, string $externalTenantId): ProductTenant
    {
        $mapping = ProductTenant::query()
            ->with('tenant')
            ->where('product_id', $product->ulid)
            ->where('external_tenant_id', $externalTenantId)
            ->first();

        if ($mapping === null || $mapping->tenant === null || $mapping->status !== Status::Enable->value) {
            throw ApiException::make(ApiErrorCode::TENANT_NOT_FOUND);
        }

        return $mapping;
    }

    /**
     * 校验 LSA 租户是否属于当前产品，并返回映射。
     */
    public function resolveTenantForProduct(Product $product, string $tenantUlid): ProductTenant
    {
        $mapping = ProductTenant::query()
            ->with('tenant')
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenantUlid)
            ->first();

        if ($mapping === null) {
            $tenantExists = Tenant::query()->where('ulid', $tenantUlid)->exists();

            throw ApiException::make(
                $tenantExists ? ApiErrorCode::TENANT_PRODUCT_MISMATCH : ApiErrorCode::TENANT_NOT_FOUND
            );
        }

        if ($mapping->tenant === null
            || $mapping->status !== Status::Enable->value
            || $mapping->tenant->status !== Status::Enable->value) {
            throw ApiException::make(ApiErrorCode::TENANT_NOT_FOUND);
        }

        return $mapping;
    }

    /**
     * 创建或返回产品用户映射。
     *
     * 同一 product + tenant + external_user_id 重复提交时返回已有映射。
     *
     * @param  array{external_user_id: string, display_name?: string|null, email?: string|null, phone?: string|null}  $data
     * @return array{mapping: ProductUserMapping, user: LsaUser, created: bool}
     */
    public function createOrResolveUserMapping(Product $product, string $tenantUlid, array $data): array
    {
        $tenantMapping = $this->resolveTenantForProduct($product, $tenantUlid);
        $tenant = $tenantMapping->tenant;
        $externalUserId = (string) $data['external_user_id'];

        $existing = $this->findMapping($product, $tenant, $externalUserId);
        if ($existing !== null && $existing->user !== null) {
            return ['mapping' => $existing, 'user' => $existing->user, 'created' => false];
        }

        try {
            return DB::transaction(function () use ($product, $tenant, $externalUserId, $data): array {
                $user = LsaUser::query()->create([
                    'username' => $this->makeUsername($product, $tenant, $externalUserId),
                    'display_name' => $data['display_name'] ?? $externalUserId,
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'password' => null,
                    'status' => Status::Enable->value,
                ]);

                $mapping = ProductUserMapping::query()->create([
                    'product_id' => $product->ulid,
                    'tenant_id' => $tenant->ulid,
                    'user_id' => $user->ulid,
                    'external_user_id' => $externalUserId,
                    'status' => Status::Enable->value,
                ]);

                return ['mapping' => $mapping, 'user' => $user, 'created' => true];
            });
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->findMapping($product, $tenant, $externalUserId);
            if ($existing !== null && $existing->user !== null) {
                return ['mapping' => $existing, 'user' => $existing->user, 'created' => false];
            }

            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '邮箱或手机号已被其他 LSA 用户占用');
        }
    }

    /**
     * 查询指定租户范围内的产品用户映射。
     */
    public function findUserMapping(Product $product, string $tenantUlid, string $externalUserId): ProductUserMapping
    {
        $tenantMapping = $this->resolveTenantForProduct($product, $tenantUlid);

        $mapping = $this->findMapping($product, $tenantMapping->tenant_id, $externalUserId);

        if ($mapping === null || $mapping->status !== Status::Enable->value) {
            throw ApiException::make(ApiErrorCode::USER_MAPPING_NOT_FOUND);
        }

        return $mapping;
    }

    private function findMapping(Product $product, Tenant|string $tenant, string $externalUserId): ?ProductUserMapping
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->ulid : $tenant;

        return ProductUserMapping::query()
            ->with('user')
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenantId)
            ->where('external_user_id', $externalUserId)
            ->first();
    }

    private function makeUsername(Product $product, Tenant $tenant, string $externalUserId): string
    {
        return 'u_' . substr(hash('sha256', $product->ulid . '|' . $tenant->ulid . '|' . $externalUserId), 0, 24);
    }
}
