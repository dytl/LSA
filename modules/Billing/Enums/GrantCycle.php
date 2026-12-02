<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

/**
 * 套餐积分发放周期。
 */
enum GrantCycle: string
{
    case ONCE = 'ONCE';

    case MONTH = 'MONTH';

    case YEAR = 'YEAR';
}
