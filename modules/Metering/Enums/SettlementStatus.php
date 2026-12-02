<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 结算状态。
 */
enum SettlementStatus: string
{
    case SETTLED = 'SETTLED';

    case REVERSED = 'REVERSED';

    case PARTIALLY_REVERSED = 'PARTIALLY_REVERSED';
}
