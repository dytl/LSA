<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

/**
 * 权益周期（数据库小写，API 输出大写）。
 */
enum EntitlementPeriod: string
{
    case DAY = 'day';

    case MONTH = 'month';

    case YEAR = 'year';

    case LIFETIME = 'lifetime';
}
