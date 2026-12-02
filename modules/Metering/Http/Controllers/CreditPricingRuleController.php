<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Metering\Models\CreditPricingRule;
use Modules\Platform\Services\AuditService;

/**
 * 产品积分换算规则后台管理。
 */
class CreditPricingRuleController extends CatchController
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return CreditPricingRule::query()
            ->with('model')
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('feature_code'), fn ($query) => $query->where('feature_code', $request->input('feature_code')))
            ->when($request->filled('model_id'), fn ($query) => $query->where('model_id', $request->input('model_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(Request $request): CreditPricingRule
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'size:26', 'exists:products,ulid'],
            'feature_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'model_id' => ['required', 'string', 'size:26', 'exists:ai_models,ulid'],
            'rule_code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('credit_pricing_rules', 'rule_code')
                    ->where(fn ($query) => $query->where('product_id', $request->input('product_id'))
                        ->where('version', $request->input('version'))),
            ],
            'version' => ['required', 'integer', 'min:1'],
            'billing_mode' => ['required', 'string', 'in:TOKEN,IMAGE,VIDEO,CALL,FIXED'],
            'input_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'output_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'image_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'video_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'fixed_credits' => ['sometimes', 'integer', 'min:0'],
            'minimum_credits' => ['sometimes', 'integer', 'min:0'],
            'rounding_mode' => ['sometimes', 'string', 'in:CEIL,FLOOR,HALF_UP'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_until' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        $rule = CreditPricingRule::query()->create($data);

        $this->audit->log('pricing.rule.created', 'credit_pricing_rule', $rule->ulid, [
            'product_id' => $rule->product_id,
            'rule_code' => $rule->rule_code,
            'version' => (int) $rule->version,
            'status' => (int) $rule->status,
        ], null, $rule->product_id);

        return $rule;
    }

    public function show(CreditPricingRule $pricingRule): CreditPricingRule
    {
        return $pricingRule->load('model');
    }

    public function update(Request $request, CreditPricingRule $pricingRule): CreditPricingRule
    {
        $productId = (string) $request->input('product_id', $pricingRule->product_id);

        $data = $request->validate([
            'product_id' => ['sometimes', 'string', 'size:26', 'exists:products,ulid'],
            'feature_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'model_id' => ['sometimes', 'string', 'size:26', 'exists:ai_models,ulid'],
            'rule_code' => ['sometimes', 'string', 'max:64'],
            'version' => [
                'sometimes',
                'integer',
                'min:1',
                Rule::unique('credit_pricing_rules', 'rule_code')
                    ->where(fn ($query) => $query->where('product_id', $productId)
                        ->where('version', $request->input('version', $pricingRule->version)))
                    ->ignore($pricingRule->getKey()),
            ],
            'billing_mode' => ['sometimes', 'string', 'in:TOKEN,IMAGE,VIDEO,CALL,FIXED'],
            'input_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'output_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'image_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'video_credit_rate' => ['sometimes', 'integer', 'min:0'],
            'fixed_credits' => ['sometimes', 'integer', 'min:0'],
            'minimum_credits' => ['sometimes', 'integer', 'min:0'],
            'rounding_mode' => ['sometimes', 'string', 'in:CEIL,FLOOR,HALF_UP'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_until' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        $pricingRule->fill($data)->save();

        $this->audit->log('pricing.rule.updated', 'credit_pricing_rule', $pricingRule->ulid, [
            'changed' => array_keys($data),
            'status' => (int) $pricingRule->status,
        ], null, $pricingRule->product_id);

        return $pricingRule->refresh();
    }

    public function destroy(CreditPricingRule $pricingRule): bool
    {
        $deleted = (bool) $pricingRule->delete();

        if ($deleted) {
            $this->audit->log('pricing.rule.deleted', 'credit_pricing_rule', $pricingRule->ulid, [
                'product_id' => $pricingRule->product_id,
                'rule_code' => $pricingRule->rule_code,
                'version' => (int) $pricingRule->version,
            ], null, $pricingRule->product_id);
        }

        return $deleted;
    }
}
