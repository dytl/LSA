<?php

declare(strict_types=1);

namespace Modules\Commerce\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Commerce\Services\PaymentService;

/**
 * 支付渠道回调入口（公开路由，按渠道签名校验）。
 */
class PaymentCallbackController
{
    public function __invoke(Request $request, string $provider, PaymentService $payments): JsonResponse
    {
        $payload = $request->json()->all();
        if ($payload === []) {
            $payload = (array) $request->all();
        }

        $headers = [
            'x-payment-timestamp' => (string) $request->header('X-Payment-Timestamp', ''),
            'x-payment-signature' => (string) $request->header('X-Payment-Signature', ''),
        ];

        $order = $payments->handleCallback($provider, $payload, $headers, $request->getContent());

        return ApiResponse::success([
            'order_id' => $order->ulid,
            'order_no' => $order->order_no,
            'status' => $order->status,
        ]);
    }
}
