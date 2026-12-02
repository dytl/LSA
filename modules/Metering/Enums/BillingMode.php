<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 积分计费模式。
 */
enum BillingMode: string
{
    case TOKEN = 'TOKEN';

    case IMAGE = 'IMAGE';

    case VIDEO = 'VIDEO';

    case CALL = 'CALL';

    case FIXED = 'FIXED';
}
