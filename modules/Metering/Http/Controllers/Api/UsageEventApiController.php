<?php

declare(strict_types=1);

namespace Modules\Metering\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Metering\Models\UsageEvent;
use Modules\Metering\Services\UsageEventService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：用量事件上报与查询。
 */
class UsageEventApiController
{
    public function store(
        Request $request,
        IdentityService $identities,
        UsageEventService $usage,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
            'request_id' => ['required', 'string', 'max:100'],
            'event_seq' => ['required', 'integer', 'min:1'],
            'feature_code' => ['sometimes', 'nullable', 'string', 'max:100'],
            'reservation_id' => ['required', 'string', 'size:26'],
            'external_user_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'model_code' => ['required', 'string', 'max:100'],
            'usage_status' => ['required', 'string', 'in:SUCCEEDED,FAILED,PARTIAL,UNKNOWN'],
            'usage' => ['required', 'array'],
            'usage.input_tokens' => ['sometimes', 'integer', 'min:0'],
            'usage.output_tokens' => ['sometimes', 'integer', 'min:0'],
            'usage.image_count' => ['sometimes', 'integer', 'min:0'],
            'usage.video_seconds' => ['sometimes', 'numeric', 'min:0'],
            'usage.audio_seconds' => ['sometimes', 'numeric', 'min:0'],
            'usage.call_count' => ['sometimes', 'integer', 'min:0'],
            'provider_request_id' => ['sometimes', 'nullable', 'string', 'max:120'],
            'occurred_at' => ['sometimes', 'nullable', 'date'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;

        $user = null;
        if (! empty($data['external_user_id'])) {
            $user = $identities->findUserMapping($product, $tenant->ulid, (string) $data['external_user_id'])->user;
        }

        $result = $usage->report($product, $tenant, $user, $data);
        /** @var UsageEvent $event */
        $event = $result['event'];

        return ApiResponse::success([
            'usage_event_id' => $event->ulid,
            'event_no' => $event->event_no,
            'request_id' => (string) $data['request_id'],
            'event_seq' => $event->event_seq,
            'status' => $event->status,
        ], 'success', $result['created'] ? 201 : 200);
    }

    public function showByRequest(
        Request $request,
        string $requestId,
        IdentityService $identities,
        UsageEventService $usage,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;
        $result = $usage->listForRequest($product, $tenant, $requestId);

        return ApiResponse::success([
            'request_id' => $requestId,
            'reservation_id' => $result['reservation']->ulid,
            'reserved_credits' => $result['reservation']->reserved_credits,
            'reservation_status' => $result['reservation']->status,
            'settled' => $result['settlement'] !== null,
            'settlement_id' => $result['settlement']?->ulid,
            'events' => $result['events']->map(static fn (UsageEvent $event): array => [
                'usage_event_id' => $event->ulid,
                'event_no' => $event->event_no,
                'event_seq' => $event->event_seq,
                'model_code' => $event->model_code_snapshot,
                'usage_status' => $event->usage_status,
                'status' => $event->status,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
            ])->all(),
        ]);
    }
}
