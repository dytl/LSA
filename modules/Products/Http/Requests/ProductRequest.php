<?php

declare(strict_types=1);

namespace Modules\Products\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Products\Models\Product;

class ProductRequest extends FormRequest
{
    public function rules(): array
    {
        $product = $this->route('product');
        $ignoreId = $product instanceof Product ? $product->getKey() : null;

        return [
            'product_code' => [
                'required',
                'string',
                'max:64',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('products', 'product_code')->ignore($ignoreId),
            ],
            'product_name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'base_url' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'config' => ['nullable', 'array'],
        ];
    }

    public function attributes(): array
    {
        return [
            'product_code' => '产品编码',
            'product_name' => '产品名称',
            'description' => '产品描述',
            'base_url' => '产品地址',
            'status' => '产品状态',
            'config' => '产品配置',
        ];
    }
}
