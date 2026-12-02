<?php

declare(strict_types=1);

namespace Modules\Products\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Products\Http\Requests\ProductRequest;
use Modules\Products\Models\Product;

class ProductController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Product::query()
            ->when($request->filled('product_code'), fn ($query) => $query->where('product_code', 'like', '%' . $request->input('product_code') . '%'))
            ->when($request->filled('product_name'), fn ($query) => $query->where('product_name', 'like', '%' . $request->input('product_name') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(ProductRequest $request): Product
    {
        return Product::query()->create($request->validated());
    }

    public function show(Product $product): Product
    {
        return $product->load('credentials');
    }

    public function update(ProductRequest $request, Product $product): Product
    {
        $product->update($request->validated());

        return $product;
    }

    public function destroy(Product $product): bool
    {
        return (bool) $product->delete();
    }
}
