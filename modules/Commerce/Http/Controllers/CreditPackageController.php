<?php

declare(strict_types=1);

namespace Modules\Commerce\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Commerce\Models\CreditPackage;

/**
 * 充值积分商品后台管理。
 */
class CreditPackageController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return CreditPackage::query()
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('package_code'), fn ($query) => $query->where('package_code', 'like', '%' . $request->input('package_code') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(Request $request): CreditPackage
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'size:26', 'exists:products,ulid'],
            'package_code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('credit_packages', 'package_code')
                    ->where(fn ($query) => $query->where('product_id', $request->input('product_id'))),
            ],
            'package_name' => ['required', 'string', 'max:190'],
            'credits' => ['required', 'integer', 'min:1'],
            'price_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'validity_days' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_until' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        return CreditPackage::query()->create($data);
    }

    public function show(CreditPackage $creditPackage): CreditPackage
    {
        return $creditPackage;
    }

    public function update(Request $request, CreditPackage $creditPackage): CreditPackage
    {
        $productId = (string) $request->input('product_id', $creditPackage->product_id);

        $data = $request->validate([
            'product_id' => ['sometimes', 'string', 'size:26', 'exists:products,ulid'],
            'package_code' => [
                'sometimes',
                'string',
                'max:64',
                Rule::unique('credit_packages', 'package_code')
                    ->where(fn ($query) => $query->where('product_id', $productId))
                    ->ignore($creditPackage->getKey()),
            ],
            'package_name' => ['sometimes', 'string', 'max:190'],
            'credits' => ['sometimes', 'integer', 'min:1'],
            'price_minor' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'validity_days' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_until' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        $creditPackage->fill($data)->save();

        return $creditPackage->refresh();
    }

    public function destroy(CreditPackage $creditPackage): bool
    {
        return (bool) $creditPackage->delete();
    }
}
