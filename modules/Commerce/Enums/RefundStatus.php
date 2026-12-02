<?php

declare(strict_types=1);

namespace Modules\Commerce\Enums;

/**
 * 退款状态。
 */
enum RefundStatus: string
{
    case PENDING = 'PENDING';

    case SUCCEEDED = 'SUCCEEDED';

    case FAILED = 'FAILED';
}
