<?php

declare(strict_types=1);

namespace Modules\Credits\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 积分不可变流水（只追加，不更新、不删除）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $ledger_no
 * @property string $wallet_id
 * @property string $tenant_id
 * @property string $product_id
 * @property string $entry_type
 * @property int $balance_delta
 * @property int $frozen_delta
 * @property int $balance_after
 * @property int $frozen_after
 */
class CreditLedgerEntry extends LsaModel
{
    protected $table = 'credit_ledger_entries';

    public const UPDATED_AT = null;

    protected $fillable = [
        'ledger_no',
        'wallet_id',
        'credit_lot_id',
        'reservation_id',
        'reservation_allocation_id',
        'tenant_id',
        'product_id',
        'entry_type',
        'balance_delta',
        'frozen_delta',
        'balance_after',
        'frozen_after',
        'business_type',
        'business_id',
        'idempotency_key',
        'description',
        'metadata',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'balance_delta' => 'integer',
        'frozen_delta' => 'integer',
        'balance_after' => 'integer',
        'frozen_after' => 'integer',
        'metadata' => 'array',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id', 'ulid');
    }
}
