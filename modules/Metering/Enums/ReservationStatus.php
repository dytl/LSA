<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 预扣状态。
 */
enum ReservationStatus: string
{
    case RESERVED = 'RESERVED';

    case AWAITING_TOPUP = 'AWAITING_TOPUP';

    case SETTLED = 'SETTLED';

    case RELEASED = 'RELEASED';

    case EXPIRED = 'EXPIRED';

    case REVIEW_REQUIRED = 'REVIEW_REQUIRED';

    /**
     * 是否仍可释放冻结额度。
     */
    public function isReleasable(): bool
    {
        return $this === self::RESERVED
            || $this === self::AWAITING_TOPUP
            || $this === self::REVIEW_REQUIRED;
    }
}
