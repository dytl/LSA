<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Metering\Models\ModelPricingVersion;
use Modules\Platform\Services\AuditService;

/**
 * 模型成本价格版本后台管理。
 */
class ModelPricingVersionController extends CatchController
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return ModelPricingVersion::query()
            ->when($request->filled('model_id'), fn ($query) => $query->where('model_id', $request->input('model_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('model_id')
            ->orderByDesc('version')
            ->paginate($limit);
    }

    public function store(Request $request): ModelPricingVersion
    {
        $data = $request->validate([
            'model_id' => ['required', 'string', 'size:26', 'exists:ai_models,ulid'],
            'version' => [
                'sometimes',
                'integer',
                'min:1',
                Rule::unique('model_pricing_versions', 'version')
                    ->where(fn ($query) => $query->where('model_id', $request->input('model_id'))),
            ],
            'currency' => ['sometimes', 'string', 'size:3'],
            'input_price_per_million' => ['sometimes', 'numeric', 'min:0'],
            'output_price_per_million' => ['sometimes', 'numeric', 'min:0'],
            'image_price' => ['sometimes', 'numeric', 'min:0'],
            'video_price_per_second' => ['sometimes', 'numeric', 'min:0'],
            'fixed_call_price' => ['sometimes', 'numeric', 'min:0'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_until' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        if (! isset($data['version'])) {
            $data['version'] = (int) ModelPricingVersion::query()
                ->where('model_id', $data['model_id'])
                ->max('version') + 1;
        }

        $data['created_at'] = now();

        $pricing = ModelPricingVersion::query()->create($data);

        $this->audit->log('pricing.version.created', 'model_pricing_version', $pricing->ulid, [
            'model_id' => $pricing->model_id,
            'version' => (int) $pricing->version,
            'status' => (int) $pricing->status,
        ]);

        return $pricing;
    }

    public function show(ModelPricingVersion $pricingVersion): ModelPricingVersion
    {
        return $pricingVersion->load('model');
    }

    public function update(Request $request, ModelPricingVersion $pricingVersion): ModelPricingVersion
    {
        $modelId = (string) $request->input('model_id', $pricingVersion->model_id);

        $data = $request->validate([
            'model_id' => ['sometimes', 'string', 'size:26', 'exists:ai_models,ulid'],
            'version' => [
                'sometimes',
                'integer',
                'min:1',
                Rule::unique('model_pricing_versions', 'version')
                    ->where(fn ($query) => $query->where('model_id', $modelId))
                    ->ignore($pricingVersion->getKey()),
            ],
            'currency' => ['sometimes', 'string', 'size:3'],
            'input_price_per_million' => ['sometimes', 'numeric', 'min:0'],
            'output_price_per_million' => ['sometimes', 'numeric', 'min:0'],
            'image_price' => ['sometimes', 'numeric', 'min:0'],
            'video_price_per_second' => ['sometimes', 'numeric', 'min:0'],
            'fixed_call_price' => ['sometimes', 'numeric', 'min:0'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_until' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
        ]);

        $pricingVersion->fill($data)->save();

        $this->audit->log('pricing.version.updated', 'model_pricing_version', $pricingVersion->ulid, [
            'changed' => array_keys($data),
            'status' => (int) $pricingVersion->status,
        ]);

        return $pricingVersion->refresh();
    }

    public function destroy(ModelPricingVersion $pricingVersion): bool
    {
        $deleted = (bool) $pricingVersion->delete();

        if ($deleted) {
            $this->audit->log('pricing.version.deleted', 'model_pricing_version', $pricingVersion->ulid, [
                'model_id' => $pricingVersion->model_id,
                'version' => (int) $pricingVersion->version,
            ]);
        }

        return $deleted;
    }
}
