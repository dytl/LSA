<?php

declare(strict_types=1);

namespace Modules\Tenants\Support;

use Catch\Enums\Status;

/**
 * 数据库状态值到 API 状态字符串的映射。
 */
final class StatusLabel
{
    public static function of(int $status): string
    {
        return $status === Status::Enable->value ? 'ACTIVE' : 'DISABLED';
    }
}
