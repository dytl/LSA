<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

use Carbon\CarbonInterface;

/**
 * 计费周期。
 */
enum BillingCycle: string
{
    case MONTH = 'month';

    case YEAR = 'year';

    case LIFETIME = 'lifetime';

    /**
     * 根据周期计算当前周期结束时间；lifetime 返回 null。
     */
    public function nextPeriodEnd(CarbonInterface $periodStart): ?CarbonInterface
    {
        return match ($this) {
            self::MONTH => $periodStart->copy()->addMonthNoOverflow(),
            self::YEAR => $periodStart->copy()->addYearNoOverflow(),
            self::LIFETIME => null,
        };
    }
}
