<?php

declare(strict_types=1);

namespace Modules\Credits\Enums;

/**
 * 积分批次来源。
 *
 * API 对外的 PURCHASED 对应库内 RECHARGE。
 */
enum CreditSourceType: string
{
    case RECHARGE = 'RECHARGE';

    case SUBSCRIPTION = 'SUBSCRIPTION';

    case GIFT = 'GIFT';

    case REFUND = 'REFUND';

    case ADJUSTMENT = 'ADJUSTMENT';
}
