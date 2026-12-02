<?php

declare(strict_types=1);

namespace Modules\Tenants\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Tenants\Http\Requests\TenantRequest;
use Modules\Tenants\Models\Tenant;

class TenantController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Tenant::query()
            ->when($request->filled('tenant_code'), fn ($query) => $query->where('tenant_code', 'like', '%' . $request->input('tenant_code') . '%'))
            ->when($request->filled('tenant_name'), fn ($query) => $query->where('tenant_name', 'like', '%' . $request->input('tenant_name') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(TenantRequest $request): Tenant
    {
        return Tenant::query()->create($request->validated());
    }

    public function show(Tenant $tenant): Tenant
    {
        return $tenant->load('productTenants');
    }

    public function update(TenantRequest $request, Tenant $tenant): Tenant
    {
        $tenant->update($request->validated());

        return $tenant;
    }

    public function destroy(Tenant $tenant): bool
    {
        return (bool) $tenant->delete();
    }
}
