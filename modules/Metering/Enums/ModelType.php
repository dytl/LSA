<?php

declare(strict_types=1);

namespace Modules\Metering\Enums;

/**
 * AI 模型类型。
 */
enum ModelType: string
{
    case TEXT = 'TEXT';

    case IMAGE = 'IMAGE';

    case VIDEO = 'VIDEO';

    case AUDIO = 'AUDIO';
}
