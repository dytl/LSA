<?php

declare(strict_types=1);

namespace Modules\Billing\Services;

use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Plan;
use Modules\Billing\Models\PlanCreditGrant;
use Modules\Billing\Models\PlanEntitlement;
use Modules\Billing\Models\PlanPrice;
use Modules\Billing\Models\PlanProduct;

/**
 * 套餐配置与快照。
 *
 * 套餐配置可调整，但已生效订阅使用 subscription_entitlements / plan_snapshot，
 * 不随套餐后续变更而改变。
 */
class PlanService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Plan
    {
        return DB::transaction(function () use ($data): Plan {
            $plan = Plan::query()->create($this->baseAttributes($data));

            $this->syncProducts($plan, $data['product_ids'] ?? []);
            $this->createPrices($plan, $data['prices'] ?? []);
            $this->syncEntitlements($plan, $data['entitlements'] ?? []);
            $this->createCreditGrants($plan, $data['credit_grants'] ?? []);

            return $plan->load('products', 'prices', 'entitlements.entitlement', 'creditGrants');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Plan $plan, array $data): Plan
    {
        return DB::transaction(function () use ($plan, $data): Plan {
            $plan->update($this->baseAttributes($data, $plan));

            if (array_key_exists('product_ids', $data)) {
                $this->syncProducts($plan, $data['product_ids'] ?? []);
            }

            if (! empty($data['prices'])) {
                // 价格变更必须新增记录，不覆盖历史价格。
                $this->createPrices($plan, $data['prices']);
            }

            if (array_key_exists('entitlements', $data)) {
                $this->syncEntitlements($plan, $data['entitlements'] ?? []);
            }

            if (! empty($data['credit_grants'])) {
                $this->createCreditGrants($plan, $data['credit_grants']);
            }

            return $plan->load('products', 'prices', 'entitlements.entitlement', 'creditGrants');
        });
    }

    /**
     * 生成订阅时使用的套餐快照。
     *
     * @return array<string, mixed>
     */
    public function snapshot(Plan $plan, ?PlanPrice $price): array
    {
        $plan->loadMissing('entitlements.entitlement', 'creditGrants');

        return [
            'plan' => [
                'plan_id' => $plan->ulid,
                'plan_code' => $plan->plan_code,
                'plan_name' => $plan->plan_name,
                'billing_cycle' => $plan->billing_cycle,
            ],
            'price' => $price === null ? null : [
                'plan_price_id' => $price->ulid,
                'price_code' => $price->price_code,
                'amount_minor' => $price->amount_minor,
                'currency' => $price->currency,
                'trial_days' => $price->trial_days,
                'billing_cycle' => $price->billing_cycle,
            ],
            'entitlements' => $plan->entitlements
                ->filter(fn (PlanEntitlement $item): bool => $item->entitlement !== null)
                ->map(fn (PlanEntitlement $item): array => [
                    'entitlement_id' => $item->entitlement_id,
                    'entitlement_code' => $item->entitlement->entitlement_code,
                    'entitlement_type' => $item->entitlement->entitlement_type,
                    'limit_value' => $item->limit_value,
                    'limit_mode' => $item->limit_mode,
                    'period' => $item->period,
                    'config' => $item->config,
                ])->values()->all(),
            'credit_grants' => $plan->creditGrants->map(fn (PlanCreditGrant $grant): array => [
                'rule_code' => $grant->rule_code,
                'version' => $grant->version,
                'credits' => $grant->credits,
                'grant_timing' => $grant->grant_timing,
                'validity_days' => $grant->validity_days,
                'grant_cycle' => $grant->grant_cycle,
            ])->values()->all(),
            'snapshotted_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function baseAttributes(array $data, ?Plan $plan = null): array
    {
        $attributes = [
            'plan_code' => $data['plan_code'] ?? $plan?->plan_code,
            'plan_name' => $data['plan_name'] ?? $plan?->plan_name,
            'description' => $data['description'] ?? null,
            'plan_type' => $data['plan_type'] ?? null,
            'billing_cycle' => $data['billing_cycle'] ?? $plan?->billing_cycle ?? 'month',
            'status' => $data['status'] ?? 1,
            'sort_order' => $data['sort_order'] ?? 0,
        ];

        return array_filter($attributes, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  list<string>  $productIds
     */
    private function syncProducts(Plan $plan, array $productIds): void
    {
        PlanProduct::query()->where('plan_id', $plan->ulid)->whereNotIn('product_id', $productIds)->delete();

        foreach (array_unique($productIds) as $productId) {
            PlanProduct::query()->firstOrCreate([
                'plan_id' => $plan->ulid,
                'product_id' => $productId,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $prices
     */
    private function createPrices(Plan $plan, array $prices): void
    {
        foreach ($prices as $price) {
            PlanPrice::query()->create([
                'plan_id' => $plan->ulid,
                'price_code' => $price['price_code'],
                'billing_cycle' => $price['billing_cycle'] ?? $plan->billing_cycle,
                'amount_minor' => (int) ($price['amount_minor'] ?? 0),
                'currency' => strtoupper((string) ($price['currency'] ?? 'CNY')),
                'trial_days' => (int) ($price['trial_days'] ?? 0),
                'effective_from' => $price['effective_from'] ?? now(),
                'effective_until' => $price['effective_until'] ?? null,
                'status' => (int) ($price['status'] ?? 1),
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncEntitlements(Plan $plan, array $items): void
    {
        PlanEntitlement::query()->where('plan_id', $plan->ulid)->delete();

        foreach ($items as $item) {
            PlanEntitlement::query()->create([
                'plan_id' => $plan->ulid,
                'entitlement_id' => $item['entitlement_id'],
                'limit_value' => (int) ($item['limit_value'] ?? 0),
                'limit_mode' => $item['limit_mode'] ?? 'HARD',
                'period' => $item['period'] ?? 'month',
                'config' => $item['config'] ?? null,
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $grants
     */
    private function createCreditGrants(Plan $plan, array $grants): void
    {
        foreach ($grants as $grant) {
            $ruleCode = (string) $grant['rule_code'];
            $productId = (string) $grant['product_id'];

            $version = (int) PlanCreditGrant::query()
                ->where('plan_id', $plan->ulid)
                ->where('product_id', $productId)
                ->where('rule_code', $ruleCode)
                ->max('version') + 1;

            PlanCreditGrant::query()->create([
                'plan_id' => $plan->ulid,
                'product_id' => $productId,
                'rule_code' => $ruleCode,
                'version' => $version,
                'credits' => (int) ($grant['credits'] ?? 0),
                'grant_timing' => $grant['grant_timing'] ?? 'ON_SUBSCRIBE',
                'validity_days' => $grant['validity_days'] ?? null,
                'grant_cycle' => $grant['grant_cycle'] ?? 'ONCE',
                'effective_from' => $grant['effective_from'] ?? now(),
                'effective_until' => $grant['effective_until'] ?? null,
                'status' => (int) ($grant['status'] ?? 1),
            ]);
        }
    }
}
