<?php

declare(strict_types=1);

namespace Modules\Commerce\Enums;

/**
 * 支付交易状态。
 */
enum PaymentStatus: string
{
    case PENDING = 'PENDING';

    case SUCCEEDED = 'SUCCEEDED';

    case FAILED = 'FAILED';

    case REFUNDED = 'REFUNDED';

    case PARTIALLY_REFUNDED = 'PARTIALLY_REFUNDED';
}
