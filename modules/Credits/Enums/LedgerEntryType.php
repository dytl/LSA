<?php

declare(strict_types=1);

namespace Modules\Credits\Enums;

/**
 * 积分流水类型（只追加）。
 */
enum LedgerEntryType: string
{
    case CREDIT_GRANT = 'CREDIT_GRANT';

    case RESERVE = 'RESERVE';

    case TOPUP_RESERVE = 'TOPUP_RESERVE';

    case CONSUME = 'CONSUME';

    case RELEASE = 'RELEASE';

    case EXPIRE = 'EXPIRE';

    case REFUND_CREDIT = 'REFUND_CREDIT';

    case REVERSAL = 'REVERSAL';

    case ADJUSTMENT = 'ADJUSTMENT';
}
