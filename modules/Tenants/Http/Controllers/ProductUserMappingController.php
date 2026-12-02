<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Controllers;

use Catch\Base\CatchController;
use Catch\Exceptions\FailedException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Tenants\Models\ProductTenant;
use Modules\Tenants\Models\ProductUserMapping;

/**
 * 产品用户映射管理。
 */
class ProductUserMappingController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return ProductUserMapping::query()
            ->with(['tenant', 'user'])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('external_user_id'), fn ($query) => $query->where('external_user_id', 'like', '%' . $request->input('external_user_id') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(Request $request): ProductUserMapping
    {
        $productId = (string) $request->input('product_id');
        $tenantId = (string) $request->input('tenant_id');

        $data = $request->validate([
            'product_id' => ['required', 'string', 'size:26', Rule::exists('products', 'ulid')],
            'tenant_id' => ['required', 'string', 'size:26', Rule::exists('tenants', 'ulid')],
            'user_id' => ['required', 'string', 'size:26', Rule::exists('users', 'ulid')],
            'external_user_id' => [
                'required', 'string', 'max:100',
                Rule::unique('product_user_mappings', 'external_user_id')
                    ->where(fn ($query) => $query->where('product_id', $productId)->where('tenant_id', $tenantId)),
            ],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        $mapped = ProductTenant::query()
            ->where('product_id', $productId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if (! $mapped) {
            throw new FailedException('该租户尚未与产品建立映射');
        }

        return ProductUserMapping::query()->create($data);
    }

    public function destroy(ProductUserMapping $mapping): bool
    {
        return (bool) $mapping->delete();
    }
}
