<?php

declare(strict_types=1);

namespace Modules\Products\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Database\Eloquent\Collection;
use Modules\Products\Http\Requests\ProductCredentialRequest;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;

class ProductCredentialController extends CatchController
{
    public function __construct(private readonly ProductCredentialService $service)
    {
    }

    public function index(Product $product): Collection
    {
        return $product->credentials()->orderByDesc('id')->get();
    }

    /**
     * 创建凭证，返回仅展示一次的 Secret 明文。
     *
     * @return array{credential: ProductCredential, secret: string}
     */
    public function store(ProductCredentialRequest $request, Product $product): array
    {
        return $this->service->issue($product, $request->validated());
    }

    /**
     * @return array{credential: ProductCredential, secret: string}
     */
    public function rotate(Product $product, ProductCredential $credential): array
    {
        $this->ensureBelongsToProduct($product, $credential);

        return $this->service->rotate($credential);
    }

    public function disable(Product $product, ProductCredential $credential): ProductCredential
    {
        $this->ensureBelongsToProduct($product, $credential);

        return $this->service->disable($credential);
    }

    public function revoke(Product $product, ProductCredential $credential): ProductCredential
    {
        $this->ensureBelongsToProduct($product, $credential);

        return $this->service->revoke($credential);
    }

    private function ensureBelongsToProduct(Product $product, ProductCredential $credential): void
    {
        abort_unless($credential->product_id === $product->ulid, 404, '凭证不属于该产品');
    }
}
