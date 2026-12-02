<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 单次模型/资源用量事件（只追加，结算后锁定）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $event_no
 * @property string $reservation_id
 * @property int $event_seq
 * @property string $tenant_id
 * @property string $product_id
 * @property string|null $user_id
 * @property string|null $feature_code
 * @property string|null $model_id
 * @property string $model_code_snapshot
 * @property string $billing_unit
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $image_count
 * @property string $video_seconds
 * @property string $audio_seconds
 * @property int $call_count
 * @property string $usage_status
 * @property bool $billable
 * @property array<string, mixed>|null $raw_usage
 * @property string $payload_hash
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property \Illuminate\Support\Carbon $reported_at
 * @property string $status
 */
class UsageEvent extends LsaModel
{
    protected $table = 'usage_events';

    public $timestamps = false;

    protected $fillable = [
        'event_no',
        'external_event_id',
        'reservation_id',
        'event_seq',
        'tenant_id',
        'product_id',
        'user_id',
        'feature_code',
        'provider_code_snapshot',
        'model_id',
        'model_code_snapshot',
        'billing_unit',
        'input_tokens',
        'output_tokens',
        'image_count',
        'video_seconds',
        'audio_seconds',
        'call_count',
        'usage_status',
        'billable',
        'raw_usage',
        'payload_hash',
        'occurred_at',
        'reported_at',
        'status',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'event_seq' => 'integer',
        'input_tokens' => 'integer',
        'output_tokens' => 'integer',
        'image_count' => 'integer',
        'video_seconds' => 'decimal:4',
        'audio_seconds' => 'decimal:4',
        'call_count' => 'integer',
        'billable' => 'boolean',
        'raw_usage' => 'array',
        'occurred_at' => 'datetime',
        'reported_at' => 'datetime',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(CreditReservation::class, 'reservation_id', 'ulid');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id', 'ulid');
    }

    public function settlementItem(): HasOne
    {
        return $this->hasOne(SettlementItem::class, 'usage_event_id', 'ulid');
    }
}
