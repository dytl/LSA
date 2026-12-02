<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AI 模型目录。
 *
 * @property int $id
 * @property string $ulid
 * @property string $provider_id
 * @property string $model_code
 * @property string $model_name
 * @property string $model_type
 * @property string $billing_unit
 * @property int $status
 * @property array<string, mixed>|null $metadata
 */
class AiModel extends LsaModel
{
    protected $table = 'ai_models';

    protected $fillable = [
        'provider_id',
        'model_code',
        'model_name',
        'model_type',
        'billing_unit',
        'status',
        'metadata',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
        'metadata' => 'array',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'provider_id', 'ulid');
    }

    public function pricingVersions(): HasMany
    {
        return $this->hasMany(ModelPricingVersion::class, 'model_id', 'ulid');
    }
}
