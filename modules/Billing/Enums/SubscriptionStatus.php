<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

/**
 * 订阅状态。
 */
enum SubscriptionStatus: string
{
    case PENDING = 'PENDING';

    case ACTIVE = 'ACTIVE';

    case PAUSED = 'PAUSED';

    case CANCELED = 'CANCELED';

    case EXPIRED = 'EXPIRED';

    /**
     * 是否可享有权益。
     */
    public function isUsable(): bool
    {
        return $this === self::ACTIVE;
    }
}
