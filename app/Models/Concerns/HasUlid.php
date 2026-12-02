<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * 为模型提供 ulid 对外标识。
 *
 * LSA 表使用 `id` 自增主键 + `ulid CHAR(26)` 唯一列，对外仅暴露 ulid。
 */
trait HasUlid
{
    public static function bootHasUlid(): void
    {
        static::creating(static function (self $model): void {
            if (empty($model->getAttribute('ulid'))) {
                $model->setAttribute('ulid', (string) Str::ulid());
            }
        });
    }

    /**
     * 路由绑定使用 ulid。
     */
    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
