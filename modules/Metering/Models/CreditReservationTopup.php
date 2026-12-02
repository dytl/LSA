<?php

declare(strict_types=1);

namespace Modules\Metering\Models;

use App\Models\LsaModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 补充预扣尝试记录（成功与失败均留痕）。
 *
 * @property int $id
 * @property string $ulid
 * @property string $reservation_id
 * @property string $wallet_id
 * @property string $topup_no
 * @property string $idempotency_key
 * @property int $requested_credits
 * @property int $granted_credits
 * @property string $status
 * @property int $attempt_no
 * @property string|null $rejection_code
 */
class CreditReservationTopup extends LsaModel
{
    protected $table = 'credit_reservation_topups';

    public $timestamps = false;

    protected $fillable = [
        'reservation_id',
        'wallet_id',
        'topup_no',
        'idempotency_key',
        'requested_credits',
        'granted_credits',
        'status',
        'attempt_no',
        'rejection_code',
        'completed_at',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['id'];

    protected $casts = [
        'requested_credits' => 'integer',
        'granted_credits' => 'integer',
        'attempt_no' => 'integer',
        'completed_at' => 'datetime',
    ];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(CreditReservation::class, 'reservation_id', 'ulid');
    }
}
