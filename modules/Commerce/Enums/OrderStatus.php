<?php

declare(strict_types=1);

namespace Modules\Commerce\Enums;

/**
 * 订单状态。
 */
enum OrderStatus: string
{
    case PENDING_PAYMENT = 'PENDING_PAYMENT';

    case PAID = 'PAID';

    case FULFILLED = 'FULFILLED';

    case CANCELLED = 'CANCELLED';

    case EXPIRED = 'EXPIRED';

    case REFUNDING = 'REFUNDING';

    case PARTIALLY_REFUNDED = 'PARTIALLY_REFUNDED';

    case REFUNDED = 'REFUNDED';

    public function isPaid(): bool
    {
        return in_array($this, [
            self::PAID,
            self::FULFILLED,
            self::REFUNDING,
            self::PARTIALLY_REFUNDED,
            self::REFUNDED,
        ], true);
    }
}
