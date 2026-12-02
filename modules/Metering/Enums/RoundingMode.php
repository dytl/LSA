<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 积分舍入规则。
 */
enum RoundingMode: string
{
    case CEIL = 'CEIL';

    case FLOOR = 'FLOOR';

    case HALF_UP = 'HALF_UP';
}
