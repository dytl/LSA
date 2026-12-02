<?php

declare(strict_types=1);

namespace Modules\Credits\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 积分钱包（tenant_id + product_id 唯一）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $wallet_group_id
 * @property string $tenant_id
 * @property string $product_id
 * @property int $total_balance
 * @property int $frozen_balance
 * @property string $status
 * @property int $version
 */
class Wallet extends LsaModel
{
    protected $table = 'wallets';

    protected $fillable = [
        'wallet_group_id',
        'tenant_id',
        'product_id',
        'total_balance',
        'frozen_balance',
        'status',
        'version',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'total_balance' => 'integer',
        'frozen_balance' => 'integer',
        'version' => 'integer',
    ];

    public function lots(): HasMany
    {
        return $this->hasMany(CreditLot::class, 'wallet_id', 'ulid');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CreditLedgerEntry::class, 'wallet_id', 'ulid');
    }

    public function availableBalance(): int
    {
        return max(0, $this->total_balance - $this->frozen_balance);
    }
}
