<?php

declare(strict_types=1);

namespace Modules\Commerce\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Enums\RefundStatus;

/**
 * 商业订单。
 *
 * @property int $id
 * @property string $ulid
 * @property string $order_no
 * @property string $tenant_id
 * @property string $product_id
 * @property string $order_type
 * @property int $total_amount_minor
 * @property int $discount_amount_minor
 * @property int $payable_amount_minor
 * @property string $currency
 * @property string $status
 * @property string $idempotency_key
 * @property array<string, mixed>|null $request_snapshot
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property \Illuminate\Support\Carbon|null $fulfilled_at
 */
class Order extends LsaModel
{
    protected $table = 'orders';

    protected $fillable = [
        'order_no',
        'tenant_id',
        'product_id',
        'order_type',
        'total_amount_minor',
        'discount_amount_minor',
        'payable_amount_minor',
        'currency',
        'status',
        'idempotency_key',
        'request_snapshot',
        'expires_at',
        'paid_at',
        'fulfilled_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id', 'idempotency_key'];

    protected $casts = [
        'total_amount_minor' => 'integer',
        'discount_amount_minor' => 'integer',
        'payable_amount_minor' => 'integer',
        'request_snapshot' => 'array',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'fulfilled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id', 'ulid');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'order_id', 'ulid');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'order_id', 'ulid');
    }

    public function succeededPayment(): ?PaymentTransaction
    {
        return $this->payments()
            ->whereIn('status', [
                \Modules\Commerce\Enums\PaymentStatus::SUCCEEDED->value,
                \Modules\Commerce\Enums\PaymentStatus::PARTIALLY_REFUNDED->value,
            ])
            ->orderByDesc('id')
            ->first();
    }

    public function refundedAmountMinor(): int
    {
        return (int) $this->refunds()
            ->where('status', RefundStatus::SUCCEEDED->value)
            ->sum('amount_minor');
    }

    public function refundableAmountMinor(): int
    {
        return max(0, $this->payable_amount_minor - $this->refundedAmountMinor());
    }

    public function isRefundable(): bool
    {
        return in_array($this->status, [
            OrderStatus::PAID->value,
            OrderStatus::FULFILLED->value,
            OrderStatus::PARTIALLY_REFUNDED->value,
        ], true);
    }
}
