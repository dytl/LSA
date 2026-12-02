<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use Illuminate\Database\Seeder;
use Modules\Billing\Models\Entitlement;
use Modules\Billing\Services\PlanService;
use Modules\Billing\Services\SubscriptionService;
use Modules\Commerce\Models\CreditPackage;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Services\OrderService;
use Modules\Commerce\Services\PaymentService;
use Modules\Commerce\Services\RefundService;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Services\CreditService;
use Modules\Metering\Models\AiModel;
use Modules\Metering\Models\AiProvider;
use Modules\Metering\Models\CreditPricingRule;
use Modules\Metering\Models\ModelPricingVersion;
use Modules\Metering\Services\ReservationService;
use Modules\Metering\Services\SettlementService;
use Modules\Metering\Services\UsageEventService;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Models\WebhookEndpoint;
use Modules\Platform\Services\AuditService;
use Modules\Platform\Services\WebhookSigner;
use Modules\Products\Models\Product;
use Modules\Products\Services\ProductCredentialService;
use Modules\Tenants\Models\ProductTenant;
use Modules\Tenants\Models\Tenant;
use Modules\Tenants\Services\IdentityService;

/**
 * 后台演示数据。
 *
 * 覆盖产品、凭证、租户、用户映射、套餐订阅、积分、计量计费、订单支付退款、
 * Webhook 与审计日志，便于在后台直接查看各页面效果。
 *
 * 幂等：检测到演示产品已存在时直接跳过；可使用
 * `php artisan catch:db:seed Common` 重复执行。
 */
return new class() extends Seeder
{
    public function run(): void
    {
        if (Product::query()->where('product_code', 'demo_ai_writer')->exists()) {
            $this->command?->info('演示数据已存在，跳过。');

            return;
        }

        // 1. 产品与凭证
        $writer = Product::query()->create([
            'product_code' => 'demo_ai_writer',
            'product_name' => '星语 AI 写作',
            'description' => '面向内容团队的 AI 写作产品（演示）',
            'status' => 1,
        ]);

        $image = Product::query()->create([
            'product_code' => 'demo_ai_image',
            'product_name' => '幻彩 AI 绘图',
            'description' => '面向设计团队的 AI 绘图产品（演示）',
            'status' => 1,
        ]);

        $credentials = app(ProductCredentialService::class);
        $credentials->issue($writer);
        $credentials->issue($image);

        // 2. 租户与产品映射
        $star = Tenant::query()->create([
            'tenant_code' => 'demo_tenant_star',
            'tenant_name' => '星河科技',
            'tenant_type' => 'COMPANY',
            'contact_name' => '张小明',
            'contact_phone' => '13800000001',
            'status' => 1,
        ]);

        $cloud = Tenant::query()->create([
            'tenant_code' => 'demo_tenant_cloud',
            'tenant_name' => '云帆智能',
            'tenant_type' => 'COMPANY',
            'contact_name' => '王大力',
            'contact_phone' => '13800000002',
            'status' => 1,
        ]);

        $aurora = Tenant::query()->create([
            'tenant_code' => 'demo_tenant_aurora',
            'tenant_name' => '极光传媒',
            'tenant_type' => 'COMPANY',
            'contact_name' => '李小红',
            'contact_phone' => '13800000003',
            'status' => 1,
        ]);

        foreach ([[$star, $writer], [$cloud, $writer], [$aurora, $writer], [$star, $image], [$cloud, $image]] as [$tenant, $product]) {
            ProductTenant::query()->create([
                'tenant_id' => $tenant->ulid,
                'product_id' => $product->ulid,
                'external_tenant_id' => 'ext_' . $tenant->tenant_code . '_' . $product->product_code,
                'external_tenant_code' => strtoupper($tenant->tenant_code),
                'status' => 1,
            ]);
        }

        $identity = app(IdentityService::class);
        $identity->createOrResolveUserMapping($writer, $star->ulid, [
            'external_user_id' => 'ext_user_zhang',
            'display_name' => '张小明',
            'email' => 'zhang@example.com',
        ]);
        $identity->createOrResolveUserMapping($writer, $star->ulid, [
            'external_user_id' => 'ext_user_li',
            'display_name' => '李小红',
            'email' => 'li@example.com',
        ]);
        $identity->createOrResolveUserMapping($writer, $cloud->ulid, [
            'external_user_id' => 'ext_user_wang',
            'display_name' => '王大力',
            'email' => 'wang@example.com',
        ]);

        // 3. 权益与套餐
        $apiCalls = Entitlement::query()->create([
            'entitlement_code' => 'demo_api_calls',
            'entitlement_name' => 'API 调用次数',
            'entitlement_type' => 'QUOTA',
            'unit' => '次',
            'description' => '每个计费周期可调用次数',
            'status' => 1,
        ]);

        $seats = Entitlement::query()->create([
            'entitlement_code' => 'demo_seats',
            'entitlement_name' => '团队席位数',
            'entitlement_type' => 'QUOTA',
            'unit' => '个',
            'description' => '可邀请的团队成员数量',
            'status' => 1,
        ]);

        $plans = app(PlanService::class);

        $basic = $plans->create([
            'plan_code' => 'DEMO_BASIC',
            'plan_name' => '星语基础版',
            'description' => '适合个人创作者',
            'billing_cycle' => 'month',
            'status' => 1,
            'sort_order' => 1,
            'product_ids' => [$writer->ulid],
            'prices' => [[
                'price_code' => 'DEMO_BASIC_MONTH',
                'billing_cycle' => 'month',
                'amount_minor' => 2900,
                'currency' => 'CNY',
            ]],
            'entitlements' => [
                ['entitlement_id' => $apiCalls->ulid, 'limit_value' => 5000, 'limit_mode' => 'HARD', 'period' => 'month'],
                ['entitlement_id' => $seats->ulid, 'limit_value' => 2, 'limit_mode' => 'HARD', 'period' => 'lifetime'],
            ],
            'credit_grants' => [[
                'product_id' => $writer->ulid,
                'rule_code' => 'DEMO_BASIC_BONUS',
                'credits' => 300,
                'validity_days' => 30,
            ]],
        ]);

        $pro = $plans->create([
            'plan_code' => 'DEMO_PRO',
            'plan_name' => '星语专业版',
            'description' => '适合内容团队，含试用期',
            'billing_cycle' => 'month',
            'status' => 1,
            'sort_order' => 2,
            'product_ids' => [$writer->ulid],
            'prices' => [[
                'price_code' => 'DEMO_PRO_MONTH',
                'billing_cycle' => 'month',
                'amount_minor' => 9900,
                'currency' => 'CNY',
                'trial_days' => 7,
            ]],
            'entitlements' => [
                ['entitlement_id' => $apiCalls->ulid, 'limit_value' => 50000, 'limit_mode' => 'HARD', 'period' => 'month'],
                ['entitlement_id' => $seats->ulid, 'limit_value' => 10, 'limit_mode' => 'HARD', 'period' => 'lifetime'],
            ],
            'credit_grants' => [[
                'product_id' => $writer->ulid,
                'rule_code' => 'DEMO_PRO_BONUS',
                'credits' => 1000,
                'validity_days' => 30,
            ]],
        ]);

        $imagePlan = $plans->create([
            'plan_code' => 'DEMO_IMAGE_STANDARD',
            'plan_name' => '幻彩标准版',
            'description' => '按张计费的绘图套餐',
            'billing_cycle' => 'month',
            'status' => 1,
            'sort_order' => 3,
            'product_ids' => [$image->ulid],
            'prices' => [[
                'price_code' => 'DEMO_IMAGE_MONTH',
                'billing_cycle' => 'month',
                'amount_minor' => 4900,
                'currency' => 'CNY',
            ]],
            'entitlements' => [
                ['entitlement_id' => $apiCalls->ulid, 'limit_value' => 20000, 'limit_mode' => 'SOFT', 'period' => 'month'],
            ],
            'credit_grants' => [[
                'product_id' => $image->ulid,
                'rule_code' => 'DEMO_IMAGE_BONUS',
                'credits' => 500,
                'validity_days' => 30,
            ]],
        ]);

        // 4. 订阅
        $subscriptions = app(SubscriptionService::class);
        $subscriptions->subscribe($star, $writer, $pro, $pro->prices()->where('billing_cycle', 'month')->first(), true);
        $subscriptions->subscribe($cloud, $writer, $basic, $basic->prices()->where('billing_cycle', 'month')->first());
        $subscriptions->subscribe($star, $image, $imagePlan, $imagePlan->prices()->where('billing_cycle', 'month')->first());

        // 5. 积分钱包与账本
        $credits = app(CreditService::class);
        $credits->grant($star, $writer, 10000, CreditSourceType::GIFT, [
            'source_ref_type' => 'DEMO_GRANT',
            'source_ref_id' => 'star_writer',
            'source_line_key' => 'demo',
            'valid_days' => 365,
            'description' => '演示初始积分',
        ]);
        $credits->grant($cloud, $writer, 6000, CreditSourceType::GIFT, [
            'source_ref_type' => 'DEMO_GRANT',
            'source_ref_id' => 'cloud_writer',
            'source_line_key' => 'demo',
            'valid_days' => 365,
            'description' => '演示初始积分',
        ]);
        $credits->grant($aurora, $writer, 3000, CreditSourceType::GIFT, [
            'source_ref_type' => 'DEMO_GRANT',
            'source_ref_id' => 'aurora_writer',
            'source_line_key' => 'demo',
            'valid_days' => 365,
            'description' => '演示初始积分',
        ]);
        $credits->grant($star, $image, 5000, CreditSourceType::GIFT, [
            'source_ref_type' => 'DEMO_GRANT',
            'source_ref_id' => 'star_image',
            'source_line_key' => 'demo',
            'valid_days' => 365,
            'description' => '演示初始积分',
        ]);

        $credits->consume($star, $writer, 320, [
            'idempotency_key' => 'demo-consume-star',
            'business_type' => 'DEMO',
            'description' => '演示消费',
        ]);

        // 6. 计量计费
        $provider = AiProvider::query()->create([
            'provider_code' => 'demo_provider',
            'provider_name' => 'OpenAI 兼容网关',
            'status' => 1,
            'config' => ['base_url' => 'https://api.example.com/v1'],
        ]);

        $chatModel = AiModel::query()->create([
            'provider_id' => $provider->ulid,
            'model_code' => 'demo-chat',
            'model_name' => '星语对话模型',
            'model_type' => 'TEXT',
            'billing_unit' => 'TOKEN',
            'status' => 1,
        ]);

        $imageModel = AiModel::query()->create([
            'provider_id' => $provider->ulid,
            'model_code' => 'demo-image',
            'model_name' => '幻彩绘图模型',
            'model_type' => 'TEXT',
            'billing_unit' => 'TOKEN',
            'status' => 1,
        ]);

        foreach ([$chatModel, $imageModel] as $model) {
            ModelPricingVersion::query()->create([
                'model_id' => $model->ulid,
                'version' => 1,
                'currency' => 'CNY',
                'input_price_per_million' => 2,
                'output_price_per_million' => 3,
                'effective_from' => now()->subDay(),
                'status' => 1,
                'created_at' => now(),
            ]);
        }

        CreditPricingRule::query()->create([
            'product_id' => $writer->ulid,
            'feature_code' => 'ai_chat',
            'model_id' => $chatModel->ulid,
            'rule_code' => 'demo_chat_rule',
            'version' => 1,
            'billing_mode' => 'TOKEN',
            'input_credit_rate' => 1000,
            'output_credit_rate' => 2000,
            'rounding_mode' => 'CEIL',
            'effective_from' => now()->subDay(),
            'status' => 1,
        ]);

        CreditPricingRule::query()->create([
            'product_id' => $image->ulid,
            'feature_code' => 'image_generate',
            'model_id' => $imageModel->ulid,
            'rule_code' => 'demo_image_rule',
            'version' => 1,
            'billing_mode' => 'TOKEN',
            'input_credit_rate' => 800,
            'output_credit_rate' => 1200,
            'rounding_mode' => 'CEIL',
            'effective_from' => now()->subDay(),
            'status' => 1,
        ]);

        // 7. 预扣、用量与结算
        $reservations = app(ReservationService::class);
        $usage = app(UsageEventService::class);
        $settlements = app(SettlementService::class);

        $normal = $reservations->create($star, $writer, null, [
            'request_id' => 'demo_req_chat_1',
            'estimated_credits' => 200,
            'feature_code' => 'ai_chat',
        ]);

        $usage->report($writer, $star, null, [
            'tenant_id' => $star->ulid,
            'request_id' => 'demo_req_chat_1',
            'event_seq' => 1,
            'feature_code' => 'ai_chat',
            'reservation_id' => $normal->ulid,
            'model_code' => 'demo-chat',
            'usage_status' => 'SUCCEEDED',
            'usage' => ['input_tokens' => 50000, 'output_tokens' => 20000],
        ]);

        $settlements->settle($normal, true);

        $overage = $reservations->create($cloud, $writer, null, [
            'request_id' => 'demo_req_overage',
            'estimated_credits' => 5,
            'feature_code' => 'ai_chat',
        ]);

        $usage->report($writer, $cloud, null, [
            'tenant_id' => $cloud->ulid,
            'request_id' => 'demo_req_overage',
            'event_seq' => 1,
            'feature_code' => 'ai_chat',
            'reservation_id' => $overage->ulid,
            'model_code' => 'demo-chat',
            'usage_status' => 'SUCCEEDED',
            'usage' => ['input_tokens' => 3000, 'output_tokens' => 1500],
        ]);

        try {
            $settlements->settle($overage, true);
        } catch (ApiException) {
            // 实际用量超过预扣，保留待补扣状态供后台演示。
        }

        $released = $reservations->create($star, $writer, null, [
            'request_id' => 'demo_req_released',
            'estimated_credits' => 100,
            'feature_code' => 'ai_chat',
        ]);
        $reservations->release($released);

        // 8. 积分商品、订单、支付与退款
        $packages = [
            ['DEMO_500', '体验礼包 500 积分', 500, 990, 365],
            ['DEMO_2000', '标准礼包 2000 积分', 2000, 2900, 365],
            ['DEMO_5000', '专业礼包 5000 积分', 5000, 6900, 365],
        ];

        foreach ($packages as [$code, $name, $amount, $price, $days]) {
            CreditPackage::query()->create([
                'product_id' => $writer->ulid,
                'package_code' => $code,
                'package_name' => $name,
                'credits' => $amount,
                'price_minor' => $price,
                'currency' => 'CNY',
                'validity_days' => $days,
                'status' => 1,
            ]);
        }

        $orders = app(OrderService::class);
        $payments = app(PaymentService::class);

        $paidOrder = $orders->create($writer, $star, 'demo-order-paid', [
            'order_type' => 'RECHARGE',
            'items' => [[
                'item_type' => 'CREDIT_PACKAGE',
                'item_code' => 'DEMO_2000',
                'quantity' => 1,
            ]],
        ]);

        $payment = $payments->initiate($paidOrder);
        $this->paySandbox($payments, (string) $payment['payment_no'], $paidOrder, 'demo_txn_paid_1');

        $refundOrder = $orders->create($writer, $cloud, 'demo-order-refund', [
            'order_type' => 'RECHARGE',
            'items' => [[
                'item_type' => 'CREDIT_PACKAGE',
                'item_code' => 'DEMO_5000',
                'quantity' => 1,
            ]],
        ]);

        $refundPayment = $payments->initiate($refundOrder);
        $this->paySandbox($payments, (string) $refundPayment['payment_no'], $refundOrder, 'demo_txn_refund_1');

        app(RefundService::class)->refund(
            $refundOrder->refresh(),
            2000,
            '演示部分退款',
            'demo-refund-1',
            'ADMIN',
            '1',
        );

        $orders->create($writer, $aurora, 'demo-order-pending', [
            'order_type' => 'RECHARGE',
            'items' => [[
                'item_type' => 'CREDIT_PACKAGE',
                'item_code' => 'DEMO_500',
                'quantity' => 1,
            ]],
        ]);

        // 9. Webhook 端点
        $signer = app(WebhookSigner::class);

        WebhookEndpoint::query()->create([
            'product_id' => $writer->ulid,
            'endpoint_url' => 'https://example.com/lsa-demo/webhook',
            'signing_secret_encrypted' => $signer->encrypt($signer->generateSecret()),
            'event_types' => WebhookEventType::values(),
            'status' => 1,
        ]);

        WebhookEndpoint::query()->create([
            'product_id' => $image->ulid,
            'endpoint_url' => 'http://127.0.0.1:9999/disabled-webhook',
            'signing_secret_encrypted' => $signer->encrypt($signer->generateSecret()),
            'event_types' => [
                WebhookEventType::SUBSCRIPTION_CREATED->value,
                WebhookEventType::ORDER_PAID->value,
            ],
            'status' => 2,
        ]);

        // 10. 审计日志
        $audit = app(AuditService::class);
        $audit->log('demo.seeded', 'system', null, [
            'products' => 2,
            'tenants' => 3,
            'orders' => 3,
        ], null, $writer->ulid);
        $audit->log('product.created', 'product', $writer->ulid, ['product_code' => 'demo_ai_writer'], null, $writer->ulid);
        $audit->log('refund.created', 'refund', $refundOrder->ulid, ['amount_minor' => 2000], $cloud->ulid, $writer->ulid);

        $this->command?->info('演示数据已生成：2 个产品、3 个租户、3 个套餐、4 个钱包、3 个订单与 Webhook 数据。');
    }

    /**
     * 模拟沙箱支付成功回调。
     */
    private function paySandbox(PaymentService $payments, string $paymentNo, Order $order, string $transactionId): void
    {
        $payload = [
            'payment_no' => $paymentNo,
            'provider_transaction_id' => $transactionId,
            'amount_minor' => $order->payable_amount_minor,
            'currency' => $order->currency,
            'status' => 'SUCCESS',
            'paid_at' => now()->toIso8601String(),
        ];

        $body = (string) json_encode($payload);
        $timestamp = (string) time();
        $signature = hash_hmac(
            'sha256',
            $timestamp . '.' . hash('sha256', $body),
            (string) config('lsa.payments.gateways.sandbox.secret', 'lsa-sandbox-secret'),
        );

        $payments->handleCallback('sandbox', $payload, [
            'x-payment-timestamp' => $timestamp,
            'x-payment-signature' => $signature,
        ], $body);
    }
};
