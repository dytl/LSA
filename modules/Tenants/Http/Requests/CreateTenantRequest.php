<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 产品 API：创建或关联商业化租户。
 *
 * 不接收 tenant_id 等 LSA 主键，产品身份只能来自已认证凭证。
 */
class CreateTenantRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'external_tenant_id' => ['required', 'string', 'max:100'],
            'external_tenant_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'tenant_name' => ['required', 'string', 'max:190'],
            'tenant_type' => ['sometimes', 'nullable', 'string', 'max:32'],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }

    public function attributes(): array
    {
        return [
            'external_tenant_id' => '产品租户 ID',
            'external_tenant_code' => '产品租户编码',
            'tenant_name' => '租户名称',
            'tenant_type' => '租户类型',
            'contact_name' => '联系人',
            'contact_phone' => '联系电话',
        ];
    }
}
