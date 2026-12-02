<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Billing\Models\Plan;

class PlanRequest extends FormRequest
{
    public function rules(): array
    {
        $plan = $this->route('plan');
        $ignoreId = $plan instanceof Plan ? $plan->getKey() : null;

        return [
            'plan_code' => [
                'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/',
                Rule::unique('plans', 'plan_code')->ignore($ignoreId),
            ],
            'plan_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'plan_type' => ['nullable', 'string', 'max:32'],
            'billing_cycle' => ['required', 'string', Rule::in(['month', 'year', 'lifetime'])],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'sort_order' => ['sometimes', 'integer'],

            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['string', 'size:26', Rule::exists('products', 'ulid')],

            'prices' => ['sometimes', 'array'],
            'prices.*.price_code' => ['required', 'string', 'max:64', Rule::unique('plan_prices', 'price_code')],
            'prices.*.billing_cycle' => ['sometimes', 'string', Rule::in(['month', 'year', 'lifetime'])],
            'prices.*.amount_minor' => ['required', 'integer', 'min:0'],
            'prices.*.currency' => ['sometimes', 'string', 'size:3'],
            'prices.*.trial_days' => ['sometimes', 'integer', 'min:0'],
            'prices.*.effective_from' => ['sometimes', 'nullable', 'date'],
            'prices.*.effective_until' => ['sometimes', 'nullable', 'date'],
            'prices.*.status' => ['sometimes', 'integer', 'in:1,2'],

            'entitlements' => ['sometimes', 'array'],
            'entitlements.*.entitlement_id' => ['required', 'string', 'size:26', Rule::exists('entitlements', 'ulid')],
            'entitlements.*.limit_value' => ['sometimes', 'integer', 'min:0'],
            'entitlements.*.limit_mode' => ['sometimes', 'string', Rule::in(['HARD', 'SOFT'])],
            'entitlements.*.period' => ['sometimes', 'string', Rule::in(['day', 'month', 'year', 'lifetime'])],
            'entitlements.*.config' => ['sometimes', 'nullable', 'array'],

            'credit_grants' => ['sometimes', 'array'],
            'credit_grants.*.product_id' => ['required', 'string', 'size:26', Rule::exists('products', 'ulid')],
            'credit_grants.*.rule_code' => ['required', 'string', 'max:64'],
            'credit_grants.*.credits' => ['required', 'integer', 'min:0'],
            'credit_grants.*.grant_timing' => ['sometimes', 'string', Rule::in(['ON_SUBSCRIBE', 'RENEWAL', 'ONE_TIME'])],
            'credit_grants.*.validity_days' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'credit_grants.*.grant_cycle' => ['sometimes', 'string', Rule::in(['ONCE', 'MONTH', 'YEAR'])],
        ];
    }

    public function attributes(): array
    {
        return [
            'plan_code' => '套餐编码',
            'plan_name' => '套餐名称',
            'billing_cycle' => '计费周期',
            'product_ids' => '适用产品',
            'prices' => '套餐价格',
            'entitlements' => '套餐权益',
            'credit_grants' => '积分发放规则',
        ];
    }
}
