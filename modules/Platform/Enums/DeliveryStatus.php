<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

/**
 * Webhook 投递状态。
 */
enum DeliveryStatus: string
{
    case PENDING = 'PENDING';

    case SUCCEEDED = 'SUCCEEDED';

    case FAILED = 'FAILED';
}
