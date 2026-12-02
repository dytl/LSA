<?php

declare(strict_types=1);

namespace Modules\Credits\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 积分批次。
 *
 * @property int $id
 * @property string $ulid
 * @property string $lot_no
 * @property string $wallet_id
 * @property string $tenant_id
 * @property string $product_id
 * @property string $source_type
 * @property int $granted_credits
 * @property int $remaining_credits
 * @property int $frozen_credits
 * @property \Illuminate\Support\Carbon|null $effective_at
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property string $status
 * @property array<string, mixed>|null $metadata
 */
class CreditLot extends LsaModel
{
    protected $table = 'credit_lots';

    protected $fillable = [
        'lot_no',
        'wallet_id',
        'tenant_id',
        'product_id',
        'source_type',
        'source_ref_type',
        'source_ref_id',
        'source_line_key',
        'granted_credits',
        'remaining_credits',
        'frozen_credits',
        'effective_at',
        'expires_at',
        'status',
        'metadata',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'granted_credits' => 'integer',
        'remaining_credits' => 'integer',
        'frozen_credits' => 'integer',
        'effective_at' => 'datetime',
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id', 'ulid');
    }

    public function availableCredits(): int
    {
        return max(0, $this->remaining_credits - $this->frozen_credits);
    }
}
