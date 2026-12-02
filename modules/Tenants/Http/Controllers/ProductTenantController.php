<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Tenants\Models\ProductTenant;

/**
 * 产品租户映射管理。
 */
class ProductTenantController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return ProductTenant::query()
            ->with(['tenant', 'product'])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('external_tenant_id'), fn ($query) => $query->where('external_tenant_id', 'like', '%' . $request->input('external_tenant_id') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(Request $request): ProductTenant
    {
        $productId = (string) $request->input('product_id');

        $data = $request->validate([
            'product_id' => ['required', 'string', 'size:26', Rule::exists('products', 'ulid')],
            'tenant_id' => [
                'required', 'string', 'size:26', Rule::exists('tenants', 'ulid'),
                Rule::unique('product_tenants', 'tenant_id')->where(fn ($query) => $query->where('product_id', $productId)),
            ],
            'external_tenant_id' => [
                'required', 'string', 'max:100',
                Rule::unique('product_tenants', 'external_tenant_id')->where(fn ($query) => $query->where('product_id', $productId)),
            ],
            'external_tenant_code' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        return ProductTenant::query()->create($data);
    }

    public function destroy(ProductTenant $mapping): bool
    {
        return (bool) $mapping->delete();
    }
}
