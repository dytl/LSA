<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

/**
 * 权益类型。
 */
enum EntitlementType: string
{
    case BOOLEAN = 'BOOLEAN';

    case QUOTA = 'QUOTA';

    case METERED = 'METERED';
}
