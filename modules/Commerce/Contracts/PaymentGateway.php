<?php

declare(strict_types=1);

namespace Modules\Commerce\Contracts;

use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\PaymentTransaction;

/**
 * 支付渠道抽象。
 *
 * V1 默认提供 sandbox 渠道用于联调；接入真实渠道时实现本接口即可。
 */
interface PaymentGateway
{
    public function provider(): string;

    /**
     * 创建或复用支付单后，返回前端/产品侧发起支付所需参数。
     *
     * @return array<string, mixed>
     */
    public function createPayment(Order $order, PaymentTransaction $payment): array;

    /**
     * 校验支付渠道回调签名与字段，返回标准化回调数据。
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return array{payment_no: string, provider_transaction_id: string, amount_minor: int, currency: string, status: string, paid_at: string|null}
     */
    public function verifyCallback(array $payload, array $headers, string $rawBody): array;

    /**
     * 发起渠道退款，返回第三方退款单号。
     */
    public function refund(PaymentTransaction $payment, string $refundNo, int $amountMinor): string;
}
