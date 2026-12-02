<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Billing\Models\Subscription;
use Modules\Billing\Services\SubscriptionService;

class SubscriptionController extends CatchController
{
    public function __construct(private readonly SubscriptionService $service)
    {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Subscription::query()
            ->with(['plan', 'tenant'])
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(Subscription $subscription): Subscription
    {
        return $subscription->load('plan', 'tenant', 'entitlementSnapshots');
    }

    public function activate(Subscription $subscription): Subscription
    {
        return $this->service->activate($subscription);
    }

    public function renew(Subscription $subscription): Subscription
    {
        return $this->service->renew($subscription);
    }

    public function pause(Subscription $subscription): Subscription
    {
        return $this->service->pause($subscription);
    }

    public function cancel(Subscription $subscription): Subscription
    {
        return $this->service->cancel($subscription);
    }
}
