<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Modules\Platform\Models\WebhookDelivery;
use Modules\Platform\Services\AuditService;
use Modules\Platform\Services\WebhookDispatcher;

/**
 * Webhook 投递日志与人工重试。
 */
class WebhookDeliveryController extends CatchController
{
    public function index(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return WebhookDelivery::query()
            ->when($request->filled('endpoint_id'), fn ($query) => $query->where('endpoint_id', $request->input('endpoint_id')))
            ->when($request->filled('event_id'), fn ($query) => $query->where('event_id', $request->input('event_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function show(WebhookDelivery $webhookDelivery): WebhookDelivery
    {
        return $webhookDelivery->load('endpoint', 'event');
    }

    public function retry(
        WebhookDelivery $webhookDelivery,
        WebhookDispatcher $dispatcher,
        AuditService $audit,
    ): WebhookDelivery {
        $dispatcher->retry($webhookDelivery);

        $audit->log('webhook.delivery.retried', 'webhook_delivery', $webhookDelivery->ulid, [
            'event_id' => $webhookDelivery->event_id,
            'endpoint_id' => $webhookDelivery->endpoint_id,
        ]);

        return $webhookDelivery->refresh()->load('endpoint', 'event');
    }
}
