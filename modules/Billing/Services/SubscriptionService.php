<?php

declare(strict_types=1);

namespace Modules\Billing\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Enums\BillingCycle;
use Modules\Billing\Enums\SubscriptionStatus;
use Modules\Billing\Models\Plan;
use Modules\Billing\Models\PlanPrice;
use Modules\Billing\Models\PlanProduct;
use Modules\Billing\Models\Subscription;
use Modules\Billing\Models\SubscriptionEntitlement;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Services\OutboxService;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 订阅生命周期。
 *
 * 同一租户同一产品 V1 只允许一个有效订阅。
 */
class SubscriptionService
{
    public function __construct(
        private readonly PlanService $plans,
        private readonly OutboxService $outbox,
    ) {
    }

    public function subscribe(Tenant $tenant, Product $product, Plan $plan, ?PlanPrice $price = null, bool $autoRenew = false): Subscription
    {
        $this->assertPlanAppliesToProduct($plan, $product);

        if ($price !== null && $price->plan_id !== $plan->ulid) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '价格不属于当前套餐');
        }

        return DB::transaction(function () use ($tenant, $product, $plan, $price, $autoRenew): Subscription {
            $exists = Subscription::query()
                ->where('tenant_id', $tenant->ulid)
                ->where('product_id', $product->ulid)
                ->whereIn('status', [
                    SubscriptionStatus::PENDING->value,
                    SubscriptionStatus::ACTIVE->value,
                    SubscriptionStatus::PAUSED->value,
                ])
                ->lockForUpdate()
                ->first();

            if ($exists !== null) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '该租户在当前产品下已存在有效订阅');
            }

            $start = now();
            $cycle = BillingCycle::tryFrom((string) ($price?->billing_cycle ?? $plan->billing_cycle)) ?? BillingCycle::MONTH;
            $trialDays = (int) ($price?->trial_days ?? 0);
            $trialEndsAt = $trialDays > 0 ? $start->copy()->addDays($trialDays) : null;

            $snapshot = $this->plans->snapshot($plan, $price);

            $subscription = Subscription::query()->create([
                'subscription_no' => 'SUB' . strtoupper(bin2hex(random_bytes(8))),
                'tenant_id' => $tenant->ulid,
                'product_id' => $product->ulid,
                'plan_id' => $plan->ulid,
                'plan_price_id' => $price?->ulid,
                'status' => SubscriptionStatus::ACTIVE->value,
                'starts_at' => $start,
                'current_period_start' => $start,
                'current_period_end' => $trialEndsAt ?? $cycle->nextPeriodEnd($start),
                'trial_ends_at' => $trialEndsAt,
                'auto_renew' => $autoRenew ? 1 : 0,
                'plan_snapshot' => $snapshot,
            ]);

            $this->createEntitlementSnapshots($subscription, $snapshot['entitlements']);

            $this->outbox->record(
                WebhookEventType::SUBSCRIPTION_CREATED->value,
                'subscription',
                $subscription->ulid,
                $product->ulid,
                $tenant->ulid,
                [
                    'subscription_id' => $subscription->ulid,
                    'subscription_no' => $subscription->subscription_no,
                    'plan_code' => $plan->plan_code,
                    'status' => $subscription->status,
                    'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                ],
            );

            return $subscription->load('entitlementSnapshots');
        });
    }

    /**
     * 续费：从当前周期结束时间顺延；已过期则从现在开始新周期。
     */
    public function renew(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription): Subscription {
            $locked = Subscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

            $cycle = BillingCycle::tryFrom((string) ($locked->plan_snapshot['plan']['billing_cycle'] ?? 'month'))
                ?? BillingCycle::MONTH;

            $base = $locked->current_period_end !== null && $locked->current_period_end->isFuture()
                ? $locked->current_period_end
                : now();

            $locked->forceFill([
                'status' => SubscriptionStatus::ACTIVE->value,
                'current_period_start' => $base,
                'current_period_end' => $cycle->nextPeriodEnd($base),
                'canceled_at' => null,
            ])->save();

            $this->outbox->record(
                WebhookEventType::SUBSCRIPTION_UPDATED->value,
                'subscription',
                $locked->ulid,
                $locked->product_id,
                $locked->tenant_id,
                [
                    'subscription_id' => $locked->ulid,
                    'subscription_no' => $locked->subscription_no,
                    'status' => $locked->status,
                    'current_period_end' => $locked->current_period_end?->toIso8601String(),
                    'change' => 'renewed',
                ],
            );

            return $locked;
        });
    }

    public function activate(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'status' => SubscriptionStatus::ACTIVE->value,
        ])->save();

        return $subscription;
    }

    public function pause(Subscription $subscription): Subscription
    {
        $subscription->forceFill([
            'status' => SubscriptionStatus::PAUSED->value,
        ])->save();

        return $subscription;
    }

    public function cancel(Subscription $subscription): Subscription
    {
        return DB::transaction(function () use ($subscription): Subscription {
            $locked = Subscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === SubscriptionStatus::CANCELED->value) {
                return $locked;
            }

            $locked->forceFill([
                'status' => SubscriptionStatus::CANCELED->value,
                'canceled_at' => now(),
            ])->save();

            $this->outbox->record(
                WebhookEventType::SUBSCRIPTION_CANCELED->value,
                'subscription',
                $locked->ulid,
                $locked->product_id,
                $locked->tenant_id,
                [
                    'subscription_id' => $locked->ulid,
                    'subscription_no' => $locked->subscription_no,
                    'status' => $locked->status,
                    'canceled_at' => $locked->canceled_at?->toIso8601String(),
                ],
            );

            return $locked;
        });
    }

    /**
     * 返回租户在产品下的最新订阅，并按到期时间自动标记过期。
     */
    public function latestFor(Product $product, Tenant $tenant): ?Subscription
    {
        $subscription = Subscription::query()
            ->where('tenant_id', $tenant->ulid)
            ->where('product_id', $product->ulid)
            ->orderByDesc('id')
            ->first();

        if ($subscription !== null) {
            $this->expireIfDue($subscription);
        }

        return $subscription;
    }

    /**
     * 返回当前可享受权益的订阅（ACTIVE 且未过周期）。
     */
    public function usableFor(Product $product, Tenant $tenant): ?Subscription
    {
        $subscription = $this->latestFor($product, $tenant);

        if ($subscription === null || $subscription->status !== SubscriptionStatus::ACTIVE->value) {
            return null;
        }

        if ($subscription->current_period_end !== null && $subscription->current_period_end->isPast()) {
            return null;
        }

        return $subscription;
    }

    public function expireIfDue(Subscription $subscription): void
    {
        if ($subscription->current_period_end === null) {
            return;
        }

        $expirable = [
            SubscriptionStatus::ACTIVE->value,
            SubscriptionStatus::PAUSED->value,
            SubscriptionStatus::PENDING->value,
        ];

        if (in_array($subscription->status, $expirable, true)
            && $subscription->current_period_end->isPast()
            && (int) $subscription->auto_renew === 0) {
            $subscription->forceFill(['status' => SubscriptionStatus::EXPIRED->value])->saveQuietly();

            $this->outbox->record(
                WebhookEventType::SUBSCRIPTION_EXPIRED->value,
                'subscription',
                $subscription->ulid,
                $subscription->product_id,
                $subscription->tenant_id,
                [
                    'subscription_id' => $subscription->ulid,
                    'subscription_no' => $subscription->subscription_no,
                    'status' => $subscription->status,
                    'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                ],
            );
        }
    }

    private function assertPlanAppliesToProduct(Plan $plan, Product $product): void
    {
        $applies = PlanProduct::query()
            ->where('plan_id', $plan->ulid)
            ->where('product_id', $product->ulid)
            ->exists();

        if (! $applies) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '套餐不适用于当前产品');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $entitlements
     */
    private function createEntitlementSnapshots(Subscription $subscription, array $entitlements): void
    {
        foreach ($entitlements as $item) {
            SubscriptionEntitlement::query()->create([
                'subscription_id' => $subscription->ulid,
                'entitlement_id' => $item['entitlement_id'],
                'entitlement_code' => $item['entitlement_code'],
                'entitlement_type' => $item['entitlement_type'],
                'limit_value' => (int) $item['limit_value'],
                'limit_mode' => $item['limit_mode'],
                'period' => $item['period'],
                'config_snapshot' => $item['config'],
            ]);
        }
    }
}
