<?php

declare(strict_types=1);

namespace Modules\Billing\Enums;

/**
 * 权益限制模式。
 */
enum LimitMode: string
{
    case HARD = 'HARD';

    case SOFT = 'SOFT';
}
