<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckEntitlementRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'string', 'size:26'],
            'entitlement_code' => ['required', 'string', 'max:100'],
            'quantity' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'tenant_id' => '租户 ID',
            'entitlement_code' => '权益编码',
            'quantity' => '数量',
        ];
    }
}
