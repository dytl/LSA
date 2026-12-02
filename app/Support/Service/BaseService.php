<?php

declare(strict_types=1);

namespace App\Support\Service;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * LSA 业务 Service 基类约定。
 *
 * - 控制器只做参数接收、流程编排与响应返回，业务逻辑落在 Service。
 * - 关键写操作必须通过 transaction() 包裹。
 * - 分页参数统一通过 perPage() 归一化，避免无上限查询。
 */
abstract class BaseService
{
    /**
     * 在数据库事务中执行。
     */
    protected function transaction(Closure $callback, int $attempts = 1): mixed
    {
        return DB::transaction($callback, $attempts);
    }

    /**
     * 归一化分页大小。
     */
    protected function perPage(?int $perPage = null, int $default = 15, int $max = 100): int
    {
        $value = $perPage ?? $default;

        return max(1, min($value, $max));
    }
}
