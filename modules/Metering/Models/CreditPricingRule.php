<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 产品积分换算规则版本。
 *
 * @property int $id
 * @property string $ulid
 * @property string $product_id
 * @property string|null $feature_code
 * @property string $model_id
 * @property string $rule_code
 * @property int $version
 * @property string $billing_mode
 * @property int $input_credit_rate
 * @property int $output_credit_rate
 * @property int $image_credit_rate
 * @property int $video_credit_rate
 * @property int $fixed_credits
 * @property int $minimum_credits
 * @property string $rounding_mode
 * @property \Illuminate\Support\Carbon|null $effective_from
 * @property \Illuminate\Support\Carbon|null $effective_until
 * @property int $status
 */
class CreditPricingRule extends LsaModel
{
    protected $table = 'credit_pricing_rules';

    protected $fillable = [
        'product_id',
        'feature_code',
        'model_id',
        'rule_code',
        'version',
        'billing_mode',
        'input_credit_rate',
        'output_credit_rate',
        'image_credit_rate',
        'video_credit_rate',
        'fixed_credits',
        'minimum_credits',
        'rounding_mode',
        'effective_from',
        'effective_until',
        'status',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'version' => 'integer',
        'input_credit_rate' => 'integer',
        'output_credit_rate' => 'integer',
        'image_credit_rate' => 'integer',
        'video_credit_rate' => 'integer',
        'fixed_credits' => 'integer',
        'minimum_credits' => 'integer',
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
        'status' => 'integer',
    ];

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'model_id', 'ulid');
    }
}
