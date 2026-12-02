<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Models\Subscription;
use Modules\Billing\Services\SubscriptionService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：查询租户订阅。
 */
class SubscriptionApiController
{
    public function show(
        string $tenant,
        Request $request,
        IdentityService $identities,
        SubscriptionService $subscriptions,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $tenantModel = $identities->resolveTenantForProduct($product, $tenant)->tenant;

        $subscription = $subscriptions->latestFor($product, $tenantModel);

        return ApiResponse::success([
            'subscription' => $subscription === null ? null : $this->present($subscription),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Subscription $subscription): array
    {
        $snapshot = $subscription->plan_snapshot ?? [];
        $plan = $snapshot['plan'] ?? [];

        return [
            'subscription_id' => $subscription->ulid,
            'product_id' => $subscription->product_id,
            'plan_code' => $plan['plan_code'] ?? null,
            'plan_name' => $plan['plan_name'] ?? null,
            'status' => $subscription->status,
            'starts_at' => $subscription->starts_at?->toIso8601String(),
            'current_period_start' => $subscription->current_period_start?->toIso8601String(),
            'current_period_end' => $subscription->current_period_end?->toIso8601String(),
            'auto_renew' => (bool) $subscription->auto_renew,
        ];
    }
}
