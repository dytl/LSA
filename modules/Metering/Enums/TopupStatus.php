<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * 补充预扣结果状态。
 */
enum TopupStatus: string
{
    case SUCCEEDED = 'SUCCEEDED';

    case INSUFFICIENT = 'INSUFFICIENT';

    case REJECTED = 'REJECTED';

    case LIMIT_EXCEEDED = 'LIMIT_EXCEEDED';
}
