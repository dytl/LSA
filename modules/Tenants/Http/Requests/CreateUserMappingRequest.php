<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 产品 API：创建或关联产品用户映射。
 */
class CreateUserMappingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'string', 'size:26'],
            'external_user_id' => ['required', 'string', 'max:100'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }

    public function attributes(): array
    {
        return [
            'tenant_id' => '租户 ID',
            'external_user_id' => '产品用户 ID',
            'display_name' => '显示名称',
            'email' => '邮箱',
            'phone' => '手机号',
        ];
    }
}
