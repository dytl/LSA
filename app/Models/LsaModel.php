<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUlid;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * LSA 业务模型基类。
 *
 * 约定：
 * - `id` 为自增主键，`ulid` 为对外唯一标识；关联列存 ULID，关系 ownerKey 使用 ulid。
 * - 时间字段使用 DATETIME，应用时区为 UTC，API 输出 ISO 8601。
 * - 默认不启用软删除；仅主数据模型按需 use SoftDeletes。
 * - 账本/结算/用量/支付/审计等模型必须保持追加式，不提供更新与删除入口。
 */
abstract class LsaModel extends Model
{
    use HasUlid;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * 对外时间统一输出 ISO 8601（UTC）。
     */
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format(DATE_ATOM);
    }
}
