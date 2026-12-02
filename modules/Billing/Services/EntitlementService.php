<?php

declare(strict_types=1);

namespace Modules\Billing\Services;

use Modules\Billing\Enums\EntitlementType;
use Modules\Billing\Enums\SubscriptionStatus;
use Modules\Billing\Models\Subscription;
use Modules\Billing\Models\SubscriptionEntitlement;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 权益读取与检查（V1 只做基础类型，不实现规则引擎）。
 */
class EntitlementService
{
    public function __construct(private readonly SubscriptionService $subscriptions)
    {
    }

    /**
     * @return array{subscription_status: string, items: list<array<string, mixed>>}
     */
    public function current(Product $product, Tenant $tenant): array
    {
        $subscription = $this->subscriptions->latestFor($product, $tenant);

        if ($subscription === null) {
            return ['subscription_status' => 'NONE', 'items' => []];
        }

        if (! $this->isUsable($subscription)) {
            return ['subscription_status' => $subscription->status, 'items' => []];
        }

        $items = $subscription->entitlementSnapshots()
            ->get()
            ->map(fn (SubscriptionEntitlement $item): array => $this->present($item))
            ->values()
            ->all();

        return ['subscription_status' => SubscriptionStatus::ACTIVE->value, 'items' => $items];
    }

    /**
     * @return array{allowed: bool, code: string, limit: int, used: int, remaining: int, period_end: string|null}
     */
    public function check(Product $product, Tenant $tenant, string $code, int $quantity = 1): array
    {
        $subscription = $this->subscriptions->latestFor($product, $tenant);
        $periodEnd = $subscription?->current_period_end?->toIso8601String();

        if ($subscription === null || ! $this->isUsable($subscription)) {
            return $this->denied($periodEnd);
        }

        $item = $subscription->entitlementSnapshots()
            ->where('entitlement_code', $code)
            ->first();

        if ($item === null) {
            return $this->denied($periodEnd);
        }

        if ($item->entitlement_type === EntitlementType::BOOLEAN->value) {
            return [
                'allowed' => true,
                'code' => 'ALLOWED',
                'limit' => 0,
                'used' => 0,
                'remaining' => 0,
                'period_end' => $periodEnd,
            ];
        }

        $limit = max(0, (int) $item->limit_value);
        // 用量统计在阶段 7 接入，此处先按未使用计算。
        $used = 0;
        $remaining = max(0, $limit - $used);

        return [
            'allowed' => $remaining >= $quantity,
            'code' => $remaining >= $quantity ? 'ALLOWED' : 'ENTITLEMENT_DENIED',
            'limit' => $limit,
            'used' => $used,
            'remaining' => $remaining,
            'period_end' => $periodEnd,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SubscriptionEntitlement $item): array
    {
        if ($item->entitlement_type === EntitlementType::BOOLEAN->value) {
            return [
                'code' => $item->entitlement_code,
                'type' => EntitlementType::BOOLEAN->value,
                'enabled' => true,
            ];
        }

        $limit = max(0, (int) $item->limit_value);

        return [
            'code' => $item->entitlement_code,
            'type' => $item->entitlement_type,
            'limit' => $limit,
            'used' => 0,
            'remaining' => $limit,
            'period' => strtoupper($item->period),
        ];
    }

    private function isUsable(Subscription $subscription): bool
    {
        if ($subscription->status !== SubscriptionStatus::ACTIVE->value) {
            return false;
        }

        return $subscription->current_period_end === null || ! $subscription->current_period_end->isPast();
    }

    /**
     * @return array{allowed: bool, code: string, limit: int, used: int, remaining: int, period_end: string|null}
     */
    private function denied(?string $periodEnd): array
    {
        return [
            'allowed' => false,
            'code' => 'ENTITLEMENT_DENIED',
            'limit' => 0,
            'used' => 0,
            'remaining' => 0,
            'period_end' => $periodEnd,
        ];
    }
}
