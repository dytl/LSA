<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Credits\Models\CreditLot;

/**
 * 预扣批次分配。
 *
 * @property int $id
 * @property string $ulid
 * @property string $reservation_id
 * @property string $wallet_id
 * @property string $credit_lot_id
 * @property int $reserved_credits
 * @property int $consumed_credits
 * @property int $released_credits
 */
class CreditReservationAllocation extends LsaModel
{
    protected $table = 'credit_reservation_allocations';

    protected $fillable = [
        'reservation_id',
        'wallet_id',
        'credit_lot_id',
        'reserved_credits',
        'consumed_credits',
        'released_credits',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'reserved_credits' => 'integer',
        'consumed_credits' => 'integer',
        'released_credits' => 'integer',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(CreditReservation::class, 'reservation_id', 'ulid');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(CreditLot::class, 'credit_lot_id', 'ulid');
    }
}
