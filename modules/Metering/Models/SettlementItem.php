<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 结算明细：每条对应一个 usage_event。
 *
 * @property int $id
 * @property string $ulid
 * @property string $settlement_id
 * @property string $usage_event_id
 * @property string|null $model_id
 * @property string|null $model_pricing_version_id
 * @property string $credit_pricing_rule_id
 * @property int $pricing_rule_version
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $image_count
 * @property string $video_seconds
 * @property int $call_count
 * @property string $model_cost_amount
 * @property int $credit_amount
 * @property string $currency
 * @property array<string, mixed>|null $calculation_snapshot
 */
class SettlementItem extends LsaModel
{
    protected $table = 'settlement_items';

    public $timestamps = false;

    protected $fillable = [
        'settlement_id',
        'usage_event_id',
        'model_id',
        'model_pricing_version_id',
        'credit_pricing_rule_id',
        'pricing_rule_version',
        'input_tokens',
        'output_tokens',
        'image_count',
        'video_seconds',
        'call_count',
        'model_cost_amount',
        'credit_amount',
        'currency',
        'calculation_snapshot',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'pricing_rule_version' => 'integer',
        'input_tokens' => 'integer',
        'output_tokens' => 'integer',
        'image_count' => 'integer',
        'video_seconds' => 'decimal:4',
        'call_count' => 'integer',
        'model_cost_amount' => 'decimal:10',
        'credit_amount' => 'integer',
        'calculation_snapshot' => 'array',
    ];

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class, 'settlement_id', 'ulid');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(UsageEvent::class, 'usage_event_id', 'ulid');
    }
}
