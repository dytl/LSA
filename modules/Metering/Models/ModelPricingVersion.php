<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 模型成本价格版本（只追加）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $model_id
 * @property int $version
 * @property string $currency
 * @property string $input_price_per_million
 * @property string $output_price_per_million
 * @property string $image_price
 * @property string $video_price_per_second
 * @property string $fixed_call_price
 * @property \Illuminate\Support\Carbon|null $effective_from
 * @property \Illuminate\Support\Carbon|null $effective_until
 * @property int $status
 */
class ModelPricingVersion extends LsaModel
{
    protected $table = 'model_pricing_versions';

    public $timestamps = false;

    protected $fillable = [
        'model_id',
        'version',
        'currency',
        'input_price_per_million',
        'output_price_per_million',
        'image_price',
        'video_price_per_second',
        'fixed_call_price',
        'effective_from',
        'effective_until',
        'status',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'version' => 'integer',
        'input_price_per_million' => 'decimal:10',
        'output_price_per_million' => 'decimal:10',
        'image_price' => 'decimal:10',
        'video_price_per_second' => 'decimal:10',
        'fixed_call_price' => 'decimal:10',
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
        'status' => 'integer',
    ];

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id', 'ulid');
    }
}
