<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Billing\Http\Requests\EntitlementRequest;
use Modules\Billing\Models\Entitlement;

class EntitlementController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Entitlement::query()
            ->when($request->filled('entitlement_code'), fn ($query) => $query->where('entitlement_code', 'like', '%' . $request->input('entitlement_code') . '%'))
            ->when($request->filled('entitlement_name'), fn ($query) => $query->where('entitlement_name', 'like', '%' . $request->input('entitlement_name') . '%'))
            ->when($request->filled('entitlement_type'), fn ($query) => $query->where('entitlement_type', $request->input('entitlement_type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(EntitlementRequest $request): Entitlement
    {
        return Entitlement::query()->create($request->validated());
    }

    public function show(Entitlement $entitlement): Entitlement
    {
        return $entitlement;
    }

    public function update(EntitlementRequest $request, Entitlement $entitlement): Entitlement
    {
        $entitlement->update($request->validated());

        return $entitlement;
    }

    public function destroy(Entitlement $entitlement): bool
    {
        return (bool) $entitlement->delete();
    }
}
