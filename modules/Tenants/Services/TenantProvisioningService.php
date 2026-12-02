<?php

declare(strict_types=1);

namespace Modules\Tenants\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Catch\Enums\Status;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\ProductTenant;
use Modules\Tenants\Models\Tenant;

/**
 * 产品 API 侧商业化租户开通。
 */
class TenantProvisioningService
{
    /**
     * 为产品开通（或返回已有）商业化租户映射。
     *
     * @param  array{external_tenant_id: string, external_tenant_code?: string|null, tenant_name: string, tenant_type?: string|null, contact_name?: string|null, contact_phone?: string|null}  $data
     * @return array{tenant: Tenant, mapping: ProductTenant, created: bool}
     */
    public function createOrResolve(Product $product, array $data): array
    {
        $externalId = (string) $data['external_tenant_id'];

        $existing = $this->findMapping($product, $externalId);
        if ($existing !== null && $existing->tenant !== null) {
            return ['tenant' => $existing->tenant, 'mapping' => $existing, 'created' => false];
        }

        try {
            return DB::transaction(function () use ($product, $data, $externalId): array {
                $tenant = Tenant::query()->create([
                    'tenant_code' => $this->makeTenantCode($data['external_tenant_code'] ?? null),
                    'tenant_name' => $data['tenant_name'],
                    'tenant_type' => $data['tenant_type'] ?? null,
                    'contact_name' => $data['contact_name'] ?? null,
                    'contact_phone' => $data['contact_phone'] ?? null,
                    'status' => Status::Enable->value,
                ]);

                $mapping = ProductTenant::query()->create([
                    'tenant_id' => $tenant->ulid,
                    'product_id' => $product->ulid,
                    'external_tenant_id' => $externalId,
                    'external_tenant_code' => $data['external_tenant_code'] ?? null,
                    'status' => Status::Enable->value,
                ]);

                return ['tenant' => $tenant, 'mapping' => $mapping, 'created' => true];
            });
        } catch (UniqueConstraintViolationException $e) {
            // 并发下另一请求已完成开通，返回已有映射。
            $existing = $this->findMapping($product, $externalId);
            if ($existing !== null && $existing->tenant !== null) {
                return ['tenant' => $existing->tenant, 'mapping' => $existing, 'created' => false];
            }

            throw $e;
        }
    }

    private function findMapping(Product $product, string $externalId): ?ProductTenant
    {
        return ProductTenant::query()
            ->with('tenant')
            ->where('product_id', $product->ulid)
            ->where('external_tenant_id', $externalId)
            ->first();
    }

    private function makeTenantCode(?string $externalCode): string
    {
        if ($externalCode !== null && $externalCode !== '') {
            if (Tenant::query()->withTrashed()->where('tenant_code', $externalCode)->exists()) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '租户编码已被使用');
            }

            return $externalCode;
        }

        do {
            $code = 'T' . strtoupper(bin2hex(random_bytes(6)));
        } while (Tenant::query()->withTrashed()->where('tenant_code', $code)->exists());

        return $code;
    }
}
