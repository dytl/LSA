<?php

declare(strict_types=1);

namespace Modules\Commerce\Http\Controllers\Api;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Services\OrderService;
use Modules\Commerce\Services\PaymentService;
use Modules\Products\Models\Product;
use Modules\Tenants\Services\IdentityService;

/**
 * 产品 API：下单、查单、获取支付参数与充值结果。
 */
class OrderApiController
{
    public function store(
        Request $request,
        IdentityService $identities,
        OrderService $orders,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
            'order_type' => ['required', 'string', 'in:NEW,RENEW,UPGRADE,RECHARGE'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.item_type' => ['required', 'string', 'in:PLAN,CREDIT_PACKAGE'],
            'items.*.item_code' => ['required', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'return_url' => ['sometimes', 'nullable', 'url', 'max:500'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;

        $order = $orders->create(
            $product,
            $tenant,
            (string) $request->header('Idempotency-Key', ''),
            $data,
        );

        return ApiResponse::success($this->present($order), 'success', 201);
    }

    public function show(
        string $order,
        Request $request,
        IdentityService $identities,
        OrderService $orders,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;
        $model = $orders->findFor($product, $tenant, $order);

        return ApiResponse::success($this->present($model));
    }

    public function payment(
        string $order,
        Request $request,
        IdentityService $identities,
        OrderService $orders,
        PaymentService $payments,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;
        $model = $orders->findFor($product, $tenant, $order);

        return ApiResponse::success($payments->initiate($model));
    }

    public function rechargeResult(
        string $order,
        Request $request,
        IdentityService $identities,
        OrderService $orders,
        PaymentService $payments,
    ): JsonResponse {
        /** @var Product $product */
        $product = $request->attributes->get('lsa_product');

        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26'],
        ]);

        $tenant = $identities->resolveTenantForProduct($product, (string) $data['tenant_id'])->tenant;
        $model = $orders->findFor($product, $tenant, $order);

        return ApiResponse::success($payments->rechargeResult($model));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'order_id' => $order->ulid,
            'order_no' => $order->order_no,
            'order_type' => $order->order_type,
            'status' => $order->status,
            'total_amount_minor' => $order->total_amount_minor,
            'discount_amount_minor' => $order->discount_amount_minor,
            'payable_amount_minor' => $order->payable_amount_minor,
            'currency' => $order->currency,
            'payment_required' => $order->status === OrderStatus::PENDING_PAYMENT->value,
            'expires_at' => $order->expires_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'items' => $order->items->map(static fn ($item): array => [
                'order_item_id' => $item->ulid,
                'item_type' => $item->item_type,
                'item_code' => $item->item_code,
                'item_name' => $item->item_name,
                'quantity' => $item->quantity,
                'unit_price_minor' => $item->unit_price_minor,
                'amount_minor' => $item->amount_minor,
            ])->all(),
        ];
    }
}
