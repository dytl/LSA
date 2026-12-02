<?php

declare(strict_types=1);

namespace Modules\Commerce\Enums;

/**
 * 订单明细类型。
 */
enum OrderItemType: string
{
    case PLAN = 'PLAN';

    case CREDIT_PACKAGE = 'CREDIT_PACKAGE';
}
