<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Billing\Http\Requests\PlanRequest;
use Modules\Billing\Models\Plan;
use Modules\Billing\Services\PlanService;

class PlanController extends CatchController
{
    public function __construct(private readonly PlanService $service)
    {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Plan::query()
            ->when($request->filled('plan_code'), fn ($query) => $query->where('plan_code', 'like', '%' . $request->input('plan_code') . '%'))
            ->when($request->filled('plan_name'), fn ($query) => $query->where('plan_name', 'like', '%' . $request->input('plan_name') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->when($request->filled('product_id'), fn ($query) => $query->whereHas('products', fn ($sub) => $sub->where('product_id', $request->input('product_id'))))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(PlanRequest $request): Plan
    {
        return $this->service->create($request->validated());
    }

    public function show(Plan $plan): Plan
    {
        return $plan->load('products.product', 'prices', 'entitlements.entitlement', 'creditGrants');
    }

    public function update(PlanRequest $request, Plan $plan): Plan
    {
        return $this->service->update($plan, $request->validated());
    }

    public function destroy(Plan $plan): bool
    {
        return (bool) $plan->delete();
    }
}
