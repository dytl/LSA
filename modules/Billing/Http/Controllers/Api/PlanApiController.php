<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Billing\Models\Plan;
use Modules\Products\Models\Product;

/**
 * 产品 API：当前产品可售套餐。
 */
class PlanApiController
{
    public function current(Request $request): JsonResponse
    {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $plans = Plan::query()
            ->whereHas('products', fn ($query) => $query->where('product_id', $product->ulid))
            ->where('status', 1)
            ->when($request->filled('billing_cycle'), fn ($query) => $query->where('billing_cycle', $request->input('billing_cycle')))
            ->with(['prices' => fn ($query) => $query->where('status', 1)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($perPage);

        $items = $plans->getCollection()->map(fn (Plan $plan): array => [
            'plan_id' => $plan->ulid,
            'plan_code' => $plan->plan_code,
            'plan_name' => $plan->plan_name,
            'billing_cycle' => $plan->billing_cycle,
            'prices' => $plan->prices->map(fn ($price): array => [
                'price_id' => $price->ulid,
                'price_code' => $price->price_code,
                'billing_cycle' => $price->billing_cycle,
                'amount_minor' => $price->amount_minor,
                'currency' => $price->currency,
                'trial_days' => $price->trial_days,
            ])->values()->all(),
        ])->values()->all();

        return ApiResponse::success([
            'items' => $items,
            'page' => $plans->currentPage(),
            'per_page' => $plans->perPage(),
            'total' => $plans->total(),
        ]);
    }
}
