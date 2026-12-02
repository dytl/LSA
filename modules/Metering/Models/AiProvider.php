<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AI 服务供应商。
 *
 * @property int $id
 * @property string $ulid
 * @property string $provider_code
 * @property string $provider_name
 * @property int $status
 * @property array<string, mixed>|null $config
 */
class AiProvider extends LsaModel
{
    protected $table = 'ai_providers';

    protected $fillable = [
        'provider_code',
        'provider_name',
        'status',
        'config',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'status' => 'integer',
        'config' => 'array',
    ];

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class, 'provider_id', 'ulid');
    }
}
