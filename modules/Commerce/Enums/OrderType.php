<?php

declare(strict_types=1);

namespace Modules\Commerce\Enums;

/**
 * 订单类型。
 */
enum OrderType: string
{
    case NEW = 'NEW';

    case RENEW = 'RENEW';

    case UPGRADE = 'UPGRADE';

    case RECHARGE = 'RECHARGE';

    public function isRecharge(): bool
    {
        return $this === self::RECHARGE;
    }
}
