<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Metering\Models\AiModel;

/**
 * AI 模型目录后台管理。
 */
class AiModelController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return AiModel::query()
            ->with('provider')
            ->when($request->filled('provider_id'), fn ($query) => $query->where('provider_id', $request->input('provider_id')))
            ->when($request->filled('model_code'), fn ($query) => $query->where('model_code', 'like', '%' . $request->input('model_code') . '%'))
            ->when($request->filled('model_type'), fn ($query) => $query->where('model_type', $request->input('model_type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function store(Request $request): AiModel
    {
        $data = $request->validate([
            'provider_id' => ['required', 'string', 'size:26', 'exists:ai_providers,ulid'],
            'model_code' => [
                'required',
                'string',
                'max:100',
                Rule::unique('ai_models', 'model_code')->where(
                    fn ($query) => $query->where('provider_id', $request->input('provider_id'))
                ),
            ],
            'model_name' => ['required', 'string', 'max:190'],
            'model_type' => ['required', 'string', 'in:TEXT,IMAGE,VIDEO,AUDIO'],
            'billing_unit' => ['required', 'string', 'in:TOKEN,IMAGE,SECOND,CALL,FIXED'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        return AiModel::query()->create($data);
    }

    public function show(AiModel $model): AiModel
    {
        return $model->load('provider', 'pricingVersions');
    }

    public function update(Request $request, AiModel $model): AiModel
    {
        $data = $request->validate([
            'provider_id' => ['sometimes', 'string', 'size:26', 'exists:ai_providers,ulid'],
            'model_code' => [
                'sometimes',
                'string',
                'max:100',
                Rule::unique('ai_models', 'model_code')
                    ->where(fn ($query) => $query->where('provider_id', $request->input('provider_id', $model->provider_id)))
                    ->ignore($model->getKey()),
            ],
            'model_name' => ['sometimes', 'string', 'max:190'],
            'model_type' => ['sometimes', 'string', 'in:TEXT,IMAGE,VIDEO,AUDIO'],
            'billing_unit' => ['sometimes', 'string', 'in:TOKEN,IMAGE,SECOND,CALL,FIXED'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        $model->fill($data)->save();

        return $model->refresh()->load('provider');
    }

    public function destroy(AiModel $model): bool
    {
        return (bool) $model->delete();
    }
}
