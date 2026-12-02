<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 用量事件处理状态。
 */
enum UsageEventStatus: string
{
    case RECEIVED = 'RECEIVED';

    case VALIDATED = 'VALIDATED';

    case SETTLED = 'SETTLED';

    case REJECTED = 'REJECTED';
}
