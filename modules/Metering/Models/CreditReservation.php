<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Credits\Models\Wallet;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\LsaUser;
use Modules\Tenants\Models\Tenant;

/**
 * 一次产品业务请求的积分预扣。
 *
 * @property int $id
 * @property string $ulid
 * @property string $reservation_no
 * @property string $request_id
 * @property string $tenant_id
 * @property string $product_id
 * @property string|null $user_id
 * @property string $wallet_id
 * @property int $estimated_credits
 * @property int $initial_reserved_credits
 * @property int $topup_total_credits
 * @property int $reserved_credits
 * @property string $status
 * @property string $idempotency_key
 * @property array<string, mixed>|null $request_snapshot
 * @property \Illuminate\Support\Carbon $expires_at
 */
class CreditReservation extends LsaModel
{
    protected $table = 'credit_reservations';

    protected $fillable = [
        'reservation_no',
        'request_id',
        'tenant_id',
        'product_id',
        'user_id',
        'wallet_id',
        'feature_code',
        'estimated_credits',
        'initial_reserved_credits',
        'topup_total_credits',
        'reserved_credits',
        'status',
        'idempotency_key',
        'request_snapshot',
        'expires_at',
        'settled_at',
        'released_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'estimated_credits' => 'integer',
        'initial_reserved_credits' => 'integer',
        'topup_total_credits' => 'integer',
        'reserved_credits' => 'integer',
        'request_snapshot' => 'array',
        'expires_at' => 'datetime',
        'settled_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function allocations(): HasMany
    {
        return $this->hasMany(CreditReservationAllocation::class, 'reservation_id', 'ulid');
    }

    public function usageEvents(): HasMany
    {
        return $this->hasMany(UsageEvent::class, 'reservation_id', 'ulid');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(Settlement::class, 'reservation_id', 'ulid');
    }

    public function wallet(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id', 'ulid');
    }

    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'ulid');
    }

    public function product(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'ulid');
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(LsaUser::class, 'user_id', 'ulid');
    }
}
