<?php

declare(strict_types=1);

namespace Modules\Metering\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Modules\Credits\Enums\CreditLotStatus;
use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\CreditLedgerService;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Enums\TopupStatus;
use Modules\Metering\Enums\UsageEventStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\CreditReservationAllocation;
use Modules\Metering\Models\CreditReservationTopup;
use Modules\Metering\Models\UsageEvent;

/**
 * 补充预扣：实际用量超过原冻结额度时追加冻结。
 *
 * 只增加冻结额度，不产生最终扣费；失败尝试同样留痕。
 */
class ReservationTopupService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly CreditLedgerService $ledger,
    ) {
    }

    /**
     * @param  array{additional_credits: int, idempotency_key?: string|null, reason?: string|null}  $data
     */
    public function topUp(CreditReservation $reservation, array $data): CreditReservation
    {
        $additional = (int) ($data['additional_credits'] ?? 0);
        if ($additional <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '补充预扣积分必须大于 0');
        }

        $key = (string) ($data['idempotency_key'] ?? '');
        if ($key === '') {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '补充预扣必须携带 Idempotency-Key');
        }

        $existing = CreditReservationTopup::query()
            ->where('reservation_id', $reservation->ulid)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing !== null) {
            return $this->resolveExisting($existing, $reservation, $additional);
        }

        $result = DB::transaction(function () use ($reservation, $additional, $key, $data): array {
            $locked = CreditReservation::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            $replay = CreditReservationTopup::query()
                ->where('reservation_id', $locked->ulid)
                ->where('idempotency_key', $key)
                ->first();

            if ($replay !== null) {
                return ['replay' => $replay, 'reservation' => $locked];
            }

            $status = ReservationStatus::tryFrom($locked->status);
            if ($status !== ReservationStatus::RESERVED && $status !== ReservationStatus::AWAITING_TOPUP) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '当前预扣状态不可补充预扣');
            }

            $events = UsageEvent::query()
                ->where('reservation_id', $locked->ulid)
                ->where('status', '!=', UsageEventStatus::REJECTED->value)
                ->orderBy('event_seq')
                ->lockForUpdate()
                ->get();

            $trial = $this->pricing->trial($locked->product_id, $events);
            $required = max(0, (int) $trial['actual_credits'] - (int) $locked->reserved_credits);

            if ($required <= 0) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '当前预扣额度已足够，无需补充');
            }

            if ($additional !== $required) {
                throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '补充额度必须等于最新结算试算差额', [
                    'required_additional_credits' => $required,
                    'requested_additional_credits' => $additional,
                ]);
            }

            $attemptNo = (int) CreditReservationTopup::query()
                ->where('reservation_id', $locked->ulid)
                ->max('attempt_no') + 1;

            $succeededCount = CreditReservationTopup::query()
                ->where('reservation_id', $locked->ulid)
                ->where('status', TopupStatus::SUCCEEDED->value)
                ->count();

            $maxAttempts = (int) config('lsa.reservations.max_topup_attempts', 5);
            $maxTotal = (int) config('lsa.reservations.max_reserved_credits', 0);

            if ($succeededCount >= $maxAttempts
                || ($maxTotal > 0 && (int) $locked->reserved_credits + $additional > $maxTotal)) {
                $this->recordAttempt(
                    $locked,
                    $key,
                    $additional,
                    0,
                    TopupStatus::LIMIT_EXCEEDED,
                    $attemptNo,
                    ApiErrorCode::RESERVATION_TOPUP_LIMIT_EXCEEDED->value,
                );

                return [
                    'error' => ApiErrorCode::RESERVATION_TOPUP_LIMIT_EXCEEDED,
                    'data' => [
                        'reservation_id' => $locked->ulid,
                        'reserved_credits' => (int) $locked->reserved_credits,
                        'requested_additional_credits' => $additional,
                    ],
                ];
            }

            $wallet = Wallet::query()->where('ulid', $locked->wallet_id)->lockForUpdate()->firstOrFail();
            $available = $wallet->availableBalance();

            if ($available < $additional) {
                $locked->forceFill(['status' => ReservationStatus::AWAITING_TOPUP->value])->save();

                $this->recordAttempt(
                    $locked,
                    $key,
                    $additional,
                    0,
                    TopupStatus::INSUFFICIENT,
                    $attemptNo,
                    ApiErrorCode::INSUFFICIENT_CREDITS->value,
                );

                return [
                    'error' => ApiErrorCode::INSUFFICIENT_CREDITS,
                    'data' => [
                        'available_credits' => $available,
                        'required_credits' => $additional,
                    ],
                ];
            }

            $lots = CreditLot::query()
                ->where('wallet_id', $wallet->ulid)
                ->where('status', CreditLotStatus::ACTIVE->value)
                ->where('effective_at', '<=', now())
                ->where(fn ($query) => $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $locked->expires_at))
                ->whereRaw('remaining_credits - frozen_credits > 0')
                ->orderByRaw('expires_at IS NULL, expires_at ASC, id ASC')
                ->lockForUpdate()
                ->get();

            $remaining = $additional;
            /** @var list<array{lot: CreditLot, credits: int}> $allocations */
            $allocations = [];

            foreach ($lots as $lot) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, $lot->availableCredits());
                if ($take <= 0) {
                    continue;
                }

                $allocations[] = ['lot' => $lot, 'credits' => $take];
                $remaining -= $take;
            }

            if ($remaining > 0) {
                $locked->forceFill(['status' => ReservationStatus::AWAITING_TOPUP->value])->save();

                $this->recordAttempt(
                    $locked,
                    $key,
                    $additional,
                    0,
                    TopupStatus::INSUFFICIENT,
                    $attemptNo,
                    ApiErrorCode::INSUFFICIENT_CREDITS->value,
                );

                return [
                    'error' => ApiErrorCode::INSUFFICIENT_CREDITS,
                    'data' => [
                        'available_credits' => $available,
                        'required_credits' => $additional,
                    ],
                ];
            }

            $topup = $this->recordAttempt(
                $locked,
                $key,
                $additional,
                $additional,
                TopupStatus::SUCCEEDED,
                $attemptNo,
                null,
            );

            $wallet->forceFill([
                'frozen_balance' => $wallet->frozen_balance + $additional,
                'version' => $wallet->version + 1,
            ])->save();

            foreach ($allocations as $allocation) {
                $lot = $allocation['lot'];
                $lot->frozen_credits += $allocation['credits'];
                $lot->save();

                $row = CreditReservationAllocation::query()->firstOrCreate(
                    [
                        'reservation_id' => $locked->ulid,
                        'credit_lot_id' => $lot->ulid,
                    ],
                    [
                        'wallet_id' => $wallet->ulid,
                        'reserved_credits' => 0,
                    ],
                );
                $row->reserved_credits += $allocation['credits'];
                $row->save();

                $this->ledger->record($wallet, LedgerEntryType::TOPUP_RESERVE, 0, $allocation['credits'], [
                    'credit_lot_id' => $lot->ulid,
                    'reservation_id' => $locked->ulid,
                    'idempotency_key' => 'topup:' . $topup->ulid . ':' . $lot->ulid,
                    'business_type' => 'RESERVATION_TOPUP',
                    'business_id' => $topup->ulid,
                    'description' => '补充预扣冻结',
                    'metadata' => [
                        'credits' => $allocation['credits'],
                        'reason' => $data['reason'] ?? null,
                    ],
                ]);
            }

            $locked->forceFill([
                'topup_total_credits' => (int) $locked->topup_total_credits + $additional,
                'reserved_credits' => (int) $locked->reserved_credits + $additional,
                'status' => ReservationStatus::RESERVED->value,
            ])->save();

            return ['reservation' => $locked->load('allocations')];
        });

        if (isset($result['error'])) {
            throw ApiException::make($result['error'], null, $result['data'] ?? null);
        }

        if (isset($result['replay'])) {
            return $this->resolveExisting($result['replay'], $result['reservation'], $additional);
        }

        return $result['reservation'];
    }

    private function resolveExisting(
        CreditReservationTopup $topup,
        CreditReservation $reservation,
        int $additional,
    ): CreditReservation {
        if ((int) $topup->requested_credits !== $additional) {
            throw ApiException::make(ApiErrorCode::IDEMPOTENCY_CONFLICT);
        }

        return match ($topup->status) {
            TopupStatus::SUCCEEDED->value => $reservation->fresh()->load('allocations'),
            TopupStatus::INSUFFICIENT->value => throw ApiException::make(ApiErrorCode::INSUFFICIENT_CREDITS, null, [
                'available_credits' => Wallet::query()->where('ulid', $reservation->wallet_id)->first()?->availableBalance() ?? 0,
                'required_credits' => (int) $topup->requested_credits,
            ]),
            TopupStatus::LIMIT_EXCEEDED->value => throw ApiException::make(ApiErrorCode::RESERVATION_TOPUP_LIMIT_EXCEEDED),
            default => throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '补充预扣请求已失败'),
        };
    }

    private function recordAttempt(
        CreditReservation $reservation,
        string $key,
        int $requested,
        int $granted,
        TopupStatus $status,
        int $attemptNo,
        ?string $rejectionCode,
    ): CreditReservationTopup {
        return CreditReservationTopup::query()->create([
            'reservation_id' => $reservation->ulid,
            'wallet_id' => $reservation->wallet_id,
            'topup_no' => 'TUP' . strtoupper(bin2hex(random_bytes(9))),
            'idempotency_key' => $key,
            'requested_credits' => $requested,
            'granted_credits' => $granted,
            'status' => $status->value,
            'attempt_no' => $attemptNo,
            'rejection_code' => $rejectionCode,
            'created_at' => now(),
            'completed_at' => now(),
        ]);
    }
}
