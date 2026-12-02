<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

/**
 * 套餐积分发放时机。
 */
enum GrantTiming: string
{
    case ON_SUBSCRIBE = 'ON_SUBSCRIBE';

    case RENEWAL = 'RENEWAL';

    case ONE_TIME = 'ONE_TIME';
}
