<?php

declare(strict_types=1);

namespace Modules\Commerce\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Modules\Commerce\Contracts\PaymentGateway;
use Modules\Commerce\Services\Gateways\SandboxPaymentGateway;

/**
 * 支付渠道解析。
 */
class PaymentGatewayManager
{
    public function driver(?string $provider = null): PaymentGateway
    {
        $provider = $provider ?: (string) config('lsa.payments.default', 'sandbox');

        return match ($provider) {
            'sandbox' => app(SandboxPaymentGateway::class),
            default => throw ApiException::make(ApiErrorCode::SERVICE_UNAVAILABLE, '支付渠道未配置：' . $provider),
        };
    }
}
