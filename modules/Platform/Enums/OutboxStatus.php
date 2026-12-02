<?php

declare(strict_types=1);

namespace Modules\Platform\Enums;

/**
 * Outbox 事件状态。
 */
enum OutboxStatus: string
{
    case PENDING = 'PENDING';

    case SENT = 'SENT';

    case FAILED = 'FAILED';
}
