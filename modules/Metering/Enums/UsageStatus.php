<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 用量事件执行状态。
 */
enum UsageStatus: string
{
    case SUCCEEDED = 'SUCCEEDED';

    case FAILED = 'FAILED';

    case PARTIAL = 'PARTIAL';

    case UNKNOWN = 'UNKNOWN';
}
