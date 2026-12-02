<?php

declare(strict_types=1);

namespace Modules\Products\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 产品注册表。
 *
 * @property int $id
 * @property string $ulid
 * @property string $product_code
 * @property string $product_name
 * @property string|null $description
 * @property string $base_url
 * @property int $status
 * @property array<string, mixed>|null $config
 */
class Product extends LsaModel
{
    use SoftDeletes;

    protected $table = 'products';

    protected $fillable = [
        'product_code',
        'product_name',
        'description',
        'base_url',
        'status',
        'config',
    ];

    /**
     * 对外只暴露 ULID。
     *
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
        'config' => 'array',
    ];

    public function credentials(): HasMany
    {
        return $this->hasMany(ProductCredential::class, 'product_id', 'ulid');
    }
}
