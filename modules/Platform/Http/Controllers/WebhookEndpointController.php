<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Models\WebhookEndpoint;
use Modules\Platform\Services\AuditService;
use Modules\Platform\Services\WebhookSigner;

/**
 * Webhook 回调配置管理。
 */
class WebhookEndpointController extends CatchController
{
    public function __construct(
        private readonly WebhookSigner $signer,
        private readonly AuditService $audit,
    ) {
    }

    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return WebhookEndpoint::query()
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', (int) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    /**
     * @return array<string, mixed>
     */
    public function store(Request $request): array
    {
        $data = $this->validatePayload($request, true);

        $secret = $this->signer->generateSecret();
        $data['signing_secret_encrypted'] = $this->signer->encrypt($secret);
        unset($data['rotate_secret']);

        $endpoint = WebhookEndpoint::query()->create($data);

        $this->audit->log('webhook.endpoint.created', 'webhook_endpoint', $endpoint->ulid, [
            'endpoint_url' => $endpoint->endpoint_url,
            'event_types' => $endpoint->event_types,
        ], null, $endpoint->product_id);

        return array_merge($endpoint->toArray(), ['secret' => $secret]);
    }

    public function show(WebhookEndpoint $webhookEndpoint): WebhookEndpoint
    {
        return $webhookEndpoint;
    }

    /**
     * @return array<string, mixed>
     */
    public function update(Request $request, WebhookEndpoint $webhookEndpoint): array
    {
        $data = $this->validatePayload($request, false);

        $rotatedSecret = null;
        if ((bool) ($data['rotate_secret'] ?? false)) {
            $rotatedSecret = $this->signer->generateSecret();
            $data['signing_secret_encrypted'] = $this->signer->encrypt($rotatedSecret);
        }
        unset($data['rotate_secret']);

        $webhookEndpoint->fill($data)->save();

        $this->audit->log('webhook.endpoint.updated', 'webhook_endpoint', $webhookEndpoint->ulid, [
            'endpoint_url' => $webhookEndpoint->endpoint_url,
            'event_types' => $webhookEndpoint->event_types,
            'status' => $webhookEndpoint->status,
            'secret_rotated' => $rotatedSecret !== null,
        ], null, $webhookEndpoint->product_id);

        $result = $webhookEndpoint->refresh()->toArray();
        if ($rotatedSecret !== null) {
            $result['secret'] = $rotatedSecret;
        }

        return $result;
    }

    public function destroy(WebhookEndpoint $webhookEndpoint): bool
    {
        $productId = $webhookEndpoint->product_id;
        $ulid = $webhookEndpoint->ulid;
        $deleted = (bool) $webhookEndpoint->delete();

        $this->audit->log('webhook.endpoint.deleted', 'webhook_endpoint', $ulid, [], null, $productId);

        return $deleted;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, bool $creating): array
    {
        $rules = [
            'product_id' => [$creating ? 'required' : 'sometimes', 'string', 'size:26', 'exists:products,ulid'],
            'endpoint_url' => [$creating ? 'required' : 'sometimes', 'url', 'max:500'],
            'event_types' => [$creating ? 'required' : 'sometimes', 'array', 'min:1'],
            'event_types.*' => ['string', 'in:' . implode(',', WebhookEventType::values())],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            'rotate_secret' => ['sometimes', 'boolean'],
        ];

        return $request->validate($rules);
    }
}
