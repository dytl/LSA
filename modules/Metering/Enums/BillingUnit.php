<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 模型计费单位。
 */
enum BillingUnit: string
{
    case TOKEN = 'TOKEN';

    case IMAGE = 'IMAGE';

    case SECOND = 'SECOND';

    case CALL = 'CALL';

    case FIXED = 'FIXED';
}
