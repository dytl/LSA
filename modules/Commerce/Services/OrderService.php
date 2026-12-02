<?php

declare(strict_types=1);

namespace Modules\Commerce\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\Plan;
use Modules\Billing\Models\PlanPrice;
use Modules\Billing\Models\PlanProduct;
use Modules\Billing\Services\PlanService;
use Modules\Commerce\Enums\OrderItemType;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Enums\OrderType;
use Modules\Commerce\Models\CreditPackage;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\OrderItem;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 订单创建与查询。
 *
 * 价格一律从 LSA 服务端商品/套餐配置读取，并把商品与价格快照写入订单明细。
 */
class OrderService
{
    public function __construct(private readonly PlanService $plans)
    {
    }

    /**
     * @param  array{order_type: string, items: list<array<string, mixed>>, return_url?: string|null}  $data
     */
    public function create(Product $product, Tenant $tenant, string $idempotencyKey, array $data): Order
    {
        if (trim($idempotencyKey) === '') {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '创建订单必须携带 Idempotency-Key');
        }

        $orderType = OrderType::tryFrom((string) ($data['order_type'] ?? ''));
        if ($orderType === null) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '订单类型无效');
        }

        $items = $this->normalizeItems($data['items'] ?? []);
        $returnUrl = isset($data['return_url']) ? (string) $data['return_url'] : null;
        $this->assertReturnUrlAllowed($returnUrl);

        $requestHash = $this->requestHash($orderType, $items, $returnUrl);

        $existing = Order::query()
            ->where('tenant_id', $tenant->ulid)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            if ($existing->product_id !== $product->ulid
                || ($existing->request_snapshot['request_hash'] ?? null) !== $requestHash) {
                throw ApiException::make(ApiErrorCode::IDEMPOTENCY_CONFLICT);
            }

            return $existing->load('items');
        }

        $lines = $orderType->isRecharge()
            ? $this->buildRechargeLines($product, $items)
            : $this->buildPlanLines($product, $orderType, $items);

        $total = array_sum(array_column($lines, 'amount_minor'));
        if ($total <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '订单金额必须大于 0');
        }

        $currency = $lines[0]['currency'];

        return DB::transaction(function () use (
            $tenant,
            $product,
            $orderType,
            $lines,
            $total,
            $currency,
            $idempotencyKey,
            $returnUrl,
            $requestHash
        ): Order {
            $order = Order::query()->create([
                'order_no' => 'ORD' . strtoupper(bin2hex(random_bytes(9))),
                'tenant_id' => $tenant->ulid,
                'product_id' => $product->ulid,
                'order_type' => $orderType->value,
                'total_amount_minor' => $total,
                'discount_amount_minor' => 0,
                'payable_amount_minor' => $total,
                'currency' => $currency,
                'status' => OrderStatus::PENDING_PAYMENT->value,
                'idempotency_key' => $idempotencyKey,
                'request_snapshot' => [
                    'request_hash' => $requestHash,
                    'return_url' => $returnUrl,
                ],
                'expires_at' => now()->addMinutes((int) config('lsa.orders.payment_expires_minutes', 30)),
            ]);

            foreach ($lines as $line) {
                OrderItem::query()->create([
                    'order_id' => $order->ulid,
                    'item_type' => $line['item_type'],
                    'item_id' => $line['item_id'],
                    'item_code' => $line['item_code'],
                    'item_name' => $line['item_name'],
                    'quantity' => $line['quantity'],
                    'unit_price_minor' => $line['unit_price_minor'],
                    'amount_minor' => $line['amount_minor'],
                    'snapshot' => $line['snapshot'],
                ]);
            }

            return $order->load('items');
        });
    }

    public function findFor(Product $product, Tenant $tenant, string $orderUlid): Order
    {
        $order = Order::query()
            ->with('items')
            ->where('product_id', $product->ulid)
            ->where('tenant_id', $tenant->ulid)
            ->where('ulid', $orderUlid)
            ->first();

        if ($order === null) {
            throw ApiException::make(ApiErrorCode::ORDER_NOT_FOUND);
        }

        return $order;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function normalizeItems(array $items): array
    {
        if ($items === []) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '订单至少需要一个商品');
        }

        if (count($items) > 20) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '订单明细不能超过 20 项');
        }

        return array_map(static function (array $item): array {
            $type = strtoupper((string) ($item['item_type'] ?? ''));
            $code = trim((string) ($item['item_code'] ?? ''));
            $quantity = (int) ($item['quantity'] ?? 0);

            if (! in_array($type, [OrderItemType::PLAN->value, OrderItemType::CREDIT_PACKAGE->value], true)
                || $code === '' || $quantity < 1 || $quantity > 100) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '订单明细参数无效');
            }

            return [
                'item_type' => $type,
                'item_code' => $code,
                'quantity' => $quantity,
            ];
        }, $items);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildRechargeLines(Product $product, array $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            if ($item['item_type'] !== OrderItemType::CREDIT_PACKAGE->value) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '充值订单只能包含积分商品');
            }

            $package = CreditPackage::query()
                ->where('product_id', $product->ulid)
                ->where('package_code', $item['item_code'])
                ->where('status', 1)
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', now()))
                ->first();

            if ($package === null) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '积分商品不存在或未上架：' . $item['item_code']);
            }

            $quantity = $item['quantity'];

            $lines[] = [
                'item_type' => OrderItemType::CREDIT_PACKAGE->value,
                'item_id' => $package->ulid,
                'item_code' => $package->package_code,
                'item_name' => $package->package_name,
                'quantity' => $quantity,
                'unit_price_minor' => $package->price_minor,
                'amount_minor' => $package->price_minor * $quantity,
                'currency' => strtoupper($package->currency),
                'snapshot' => [
                    'package_code' => $package->package_code,
                    'package_name' => $package->package_name,
                    'credits' => $package->credits,
                    'price_minor' => $package->price_minor,
                    'currency' => $package->currency,
                    'validity_days' => $package->validity_days,
                ],
            ];
        }

        $this->assertSingleCurrency($lines);

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildPlanLines(Product $product, OrderType $orderType, array $items): array
    {
        if (count($items) !== 1 || $items[0]['item_type'] !== OrderItemType::PLAN->value) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '套餐订单必须且只能包含一个套餐商品');
        }

        if ($items[0]['quantity'] !== 1) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '套餐订单数量必须为 1');
        }

        $plan = Plan::query()
            ->where('plan_code', $items[0]['item_code'])
            ->where('status', 1)
            ->first();

        if ($plan === null) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '套餐不存在或已停用');
        }

        $applies = PlanProduct::query()
            ->where('plan_id', $plan->ulid)
            ->where('product_id', $product->ulid)
            ->exists();

        if (! $applies) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '套餐不适用于当前产品');
        }

        $price = PlanPrice::query()
            ->where('plan_id', $plan->ulid)
            ->where('status', 1)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhere('effective_until', '>', now()))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if ($price === null) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '套餐没有生效价格');
        }

        return [[
            'item_type' => OrderItemType::PLAN->value,
            'item_id' => $plan->ulid,
            'item_code' => $plan->plan_code,
            'item_name' => $plan->plan_name,
            'quantity' => 1,
            'unit_price_minor' => $price->amount_minor,
            'amount_minor' => $price->amount_minor,
            'currency' => strtoupper($price->currency),
            'order_type' => $orderType->value,
            'snapshot' => $this->plans->snapshot($plan, $price),
        ]];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertSingleCurrency(array $lines): void
    {
        $currencies = array_unique(array_column($lines, 'currency'));
        if (count($currencies) > 1) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '同一订单不能包含多种币种');
        }
    }

    private function assertReturnUrlAllowed(?string $returnUrl): void
    {
        if ($returnUrl === null || $returnUrl === '') {
            return;
        }

        $allowedHosts = (array) config('lsa.orders.allowed_return_hosts', []);
        if ($allowedHosts === []) {
            return;
        }

        $host = parse_url($returnUrl, PHP_URL_HOST);
        if (! is_string($host) || ! in_array($host, $allowedHosts, true)) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, 'return_url 不在允许的域名白名单内');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function requestHash(OrderType $orderType, array $items, ?string $returnUrl): string
    {
        return hash('sha256', (string) json_encode([
            'order_type' => $orderType->value,
            'items' => $items,
            'return_url' => $returnUrl,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
