<?php

declare(strict_types=1);

namespace Modules\Credits\Enums;

enum CreditLotStatus: string
{
    case PENDING = 'PENDING';

    case ACTIVE = 'ACTIVE';

    case DEPLETED = 'DEPLETED';

    case EXPIRED = 'EXPIRED';

    case REVOKED = 'REVOKED';
}
