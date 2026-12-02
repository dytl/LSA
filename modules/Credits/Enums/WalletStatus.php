<?php

declare(strict_types=1);

namespace Modules\Credits\Enums;

enum WalletStatus: string
{
    case ACTIVE = 'ACTIVE';

    case FROZEN = 'FROZEN';

    case CLOSED = 'CLOSED';
}
