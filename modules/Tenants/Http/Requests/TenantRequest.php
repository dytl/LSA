<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Tenants\Models\Tenant;

class TenantRequest extends FormRequest
{
    public function rules(): array
    {
        $tenant = $this->route('tenant');
        $ignoreId = $tenant instanceof Tenant ? $tenant->getKey() : null;

        return [
            'tenant_code' => [
                'required',
                'string',
                'max:64',
                'regex:/^[A-Za-z0-9_\-]+$/',
                Rule::unique('tenants', 'tenant_code')->ignore($ignoreId),
            ],
            'tenant_name' => ['required', 'string', 'max:190'],
            'tenant_type' => ['nullable', 'string', 'max:32'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ];
    }

    public function attributes(): array
    {
        return [
            'tenant_code' => '租户编码',
            'tenant_name' => '租户名称',
            'tenant_type' => '租户类型',
            'contact_name' => '联系人',
            'contact_phone' => '联系电话',
            'status' => '状态',
        ];
    }
}
