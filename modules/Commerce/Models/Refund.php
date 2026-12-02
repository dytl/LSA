<?php

declare(strict_types=1);

namespace Modules\Commerce\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 退款记录。
 *
 * @property int $id
 * @property string $ulid
 * @property string $refund_no
 * @property string $order_id
 * @property string $payment_transaction_id
 * @property int $amount_minor
 * @property string|null $reason
 * @property string $status
 * @property string|null $provider_refund_id
 * @property int $credit_reversed
 * @property string|null $operator_type
 * @property string|null $operator_id
 * @property string|null $idempotency_key
 * @property array<string, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $refunded_at
 */
class Refund extends LsaModel
{
    protected $table = 'refunds';

    protected $fillable = [
        'refund_no',
        'order_id',
        'payment_transaction_id',
        'amount_minor',
        'reason',
        'status',
        'provider_refund_id',
        'credit_reversed',
        'operator_type',
        'operator_id',
        'idempotency_key',
        'metadata',
        'refunded_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'amount_minor' => 'integer',
        'credit_reversed' => 'integer',
        'metadata' => 'array',
        'refunded_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'ulid');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id', 'ulid');
    }
}
