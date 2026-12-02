<?php

declare(strict_types=1);

namespace Modules\Products\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 产品 HMAC 接入凭证。
 *
 * Secret 只保存 Crypt 加密后的密文与指纹，明文仅在创建/轮换时返回一次。
 *
 * @property int $id
 * @property string $ulid
 * @property string $product_id products.ulid
 * @property string $key_id
 * @property string $secret_encrypted
 * @property string $secret_fingerprint
 * @property string $environment
 * @property list<string>|null $scopes
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $valid_from
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property string|null $rotated_from_id
 * @property \Illuminate\Support\Carbon|null $last_used_at
 */
class ProductCredential extends LsaModel
{
    protected $table = 'product_credentials';

    protected $fillable = [
        'product_id',
        'key_id',
        'secret_encrypted',
        'secret_fingerprint',
        'environment',
        'scopes',
        'status',
        'valid_from',
        'expires_at',
        'rotated_from_id',
        'last_used_at',
    ];

    /**
     * Secret 密文与自增主键不对外输出。
     *
     * @var list<string>
     */
    protected $hidden = ['id', 'secret_encrypted'];

    protected $casts = [
        'scopes' => 'array',
        'valid_from' => 'datetime',
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ulid');
    }
}
