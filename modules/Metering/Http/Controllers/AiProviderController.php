<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Metering\Models\AiProvider;

/**
 * AI 供应商后台管理。
 */
class AiProviderController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return AiProvider::query()
            ->when($request->filled('provider_code'), fn ($query) => $query->where('provider_code', 'like', '%' . $request->input('provider_code') . '%'))
            ->when($request->filled('provider_name'), fn ($query) => $query->where('provider_name', 'like', '%' . $request->input('provider_name') . '%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(Request $request): AiProvider
    {
        $data = $request->validate([
            'provider_code' => ['required', 'string', 'max:64', Rule::unique('ai_providers', 'provider_code')],
            'provider_name' => ['required', 'string', 'max:100'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'config' => ['sometimes', 'nullable', 'array'],
        ]);

        return AiProvider::query()->create($data);
    }

    public function show(AiProvider $provider): AiProvider
    {
        return $provider->load('models');
    }

    public function update(Request $request, AiProvider $provider): AiProvider
    {
        $data = $request->validate([
            'provider_code' => [
                'sometimes',
                'string',
                'max:64',
                Rule::unique('ai_providers', 'provider_code')->ignore($provider->getKey()),
            ],
            'provider_name' => ['sometimes', 'string', 'max:100'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'config' => ['sometimes', 'nullable', 'array'],
        ]);

        $provider->fill($data)->save();

        return $provider->refresh();
    }

    public function destroy(AiProvider $provider): bool
    {
        return (bool) $provider->delete();
    }
}
