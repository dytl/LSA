<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Billing\Models\Entitlement;

class EntitlementRequest extends FormRequest
{
    public function rules(): array
    {
        $entitlement = $this->route('entitlement');
        $ignoreId = $entitlement instanceof Entitlement ? $entitlement->getKey() : null;

        return [
            'entitlement_code' => [
                'required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/',
                Rule::unique('entitlements', 'entitlement_code')->ignore($ignoreId),
            ],
            'entitlement_name' => ['required', 'string', 'max:100'],
            'entitlement_type' => ['required', 'string', Rule::in(['BOOLEAN', 'QUOTA', 'METERED'])],
            'unit' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ];
    }

    public function attributes(): array
    {
        return [
            'entitlement_code' => '权益编码',
            'entitlement_name' => '权益名称',
            'entitlement_type' => '权益类型',
        ];
    }
}
