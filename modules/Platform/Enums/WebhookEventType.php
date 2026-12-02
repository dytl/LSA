<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

/**
 * Webhook 事件类型。
 */
enum WebhookEventType: string
{
    case SUBSCRIPTION_CREATED = 'subscription.created';

    case SUBSCRIPTION_UPDATED = 'subscription.updated';

    case SUBSCRIPTION_EXPIRED = 'subscription.expired';

    case SUBSCRIPTION_CANCELED = 'subscription.canceled';

    case ENTITLEMENT_UPDATED = 'entitlement.updated';

    case WALLET_CREDITED = 'wallet.credited';

    case WALLET_ADJUSTED = 'wallet.adjusted';

    case CREDIT_RESERVATION_EXPIRED = 'credit.reservation.expired';

    case CREDIT_SETTLED = 'credit.settled';

    case ORDER_PAID = 'order.paid';

    case ORDER_REFUNDED = 'order.refunded';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
