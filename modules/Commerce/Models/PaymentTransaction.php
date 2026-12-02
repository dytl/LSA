<?php

declare(strict_types=1);

namespace Modules\Commerce\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 支付交易。
 *
 * @property int $id
 * @property string $ulid
 * @property string $order_id
 * @property string $payment_no
 * @property string $provider
 * @property string|null $provider_transaction_id
 * @property int $amount_minor
 * @property string $currency
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property array<string, mixed>|null $callback_data
 */
class PaymentTransaction extends LsaModel
{
    protected $table = 'payment_transactions';

    protected $fillable = [
        'order_id',
        'payment_no',
        'provider',
        'provider_transaction_id',
        'amount_minor',
        'currency',
        'status',
        'paid_at',
        'callback_data',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'amount_minor' => 'integer',
        'paid_at' => 'datetime',
        'callback_data' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'ulid');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'payment_transaction_id', 'ulid');
    }
}
