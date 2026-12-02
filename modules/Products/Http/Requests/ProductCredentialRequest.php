<?php

declare(strict_types=1);

namespace Modules\Products\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Products\Enums\CredentialEnvironment;

class ProductCredentialRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'environment' => [
                'sometimes',
                'string',
                Rule::in(array_map(static fn (CredentialEnvironment $case): string => $case->value, CredentialEnvironment::cases())),
            ],
            'scopes' => ['sometimes', 'array'],
            'scopes.*' => ['string', 'max:100'],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ];
    }

    public function attributes(): array
    {
        return [
            'environment' => '环境',
            'scopes' => '权限范围',
            'expires_at' => '过期时间',
        ];
    }
}
