<?php

declare(strict_types=1);

namespace Modules\Commerce\Services\Gateways;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Modules\Commerce\Contracts\PaymentGateway;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\PaymentTransaction;

/**
 * 沙箱支付渠道。
 *
 * 回调签名：HMAC-SHA256(secret, timestamp + "." + sha256(rawBody))。
 * 仅用于联调与自动化测试，不接入真实资金。
 */
class SandboxPaymentGateway implements PaymentGateway
{
    public function provider(): string
    {
        return 'sandbox';
    }

    public function createPayment(Order $order, PaymentTransaction $payment): array
    {
        return [
            'provider' => $this->provider(),
            'payment_no' => $payment->payment_no,
            'order_no' => $order->order_no,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'callback_url' => url('/api/v1/payments/callbacks/sandbox'),
            'expires_at' => $order->expires_at?->toIso8601String(),
        ];
    }

    public function verifyCallback(array $payload, array $headers, string $rawBody): array
    {
        $timestamp = (string) ($headers['x-payment-timestamp'] ?? '');
        $signature = (string) ($headers['x-payment-signature'] ?? '');

        if ($timestamp === '' || $signature === '' || abs(time() - (int) $timestamp) > 300) {
            throw ApiException::make(ApiErrorCode::UNAUTHENTICATED, '支付回调签名或时间戳无效');
        }

        $canonical = $timestamp . '.' . hash('sha256', $rawBody);
        $expected = hash_hmac('sha256', $canonical, $this->secret());

        if (! hash_equals($expected, strtolower($signature))) {
            throw ApiException::make(ApiErrorCode::UNAUTHENTICATED, '支付回调签名无效');
        }

        $paymentNo = (string) ($payload['payment_no'] ?? '');
        $transactionId = (string) ($payload['provider_transaction_id'] ?? '');
        $currency = strtoupper((string) ($payload['currency'] ?? ''));
        $status = strtoupper((string) ($payload['status'] ?? ''));

        if ($paymentNo === '' || $transactionId === '' || $currency === ''
            || ! isset($payload['amount_minor']) || $status === '') {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '支付回调字段不完整');
        }

        return [
            'payment_no' => $paymentNo,
            'provider_transaction_id' => $transactionId,
            'amount_minor' => (int) $payload['amount_minor'],
            'currency' => $currency,
            'status' => $status,
            'paid_at' => isset($payload['paid_at']) ? (string) $payload['paid_at'] : null,
        ];
    }

    public function refund(PaymentTransaction $payment, string $refundNo, int $amountMinor): string
    {
        if ($amountMinor <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '退款金额必须大于 0');
        }

        return 'SBXREF' . strtoupper(bin2hex(random_bytes(8)));
    }

    private function secret(): string
    {
        return (string) config('lsa.payments.gateways.sandbox.secret', 'lsa-sandbox-secret');
    }
}
