<?php

declare(strict_types=1);

namespace Modules\Credits\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Credits\Enums\CreditLotStatus;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Platform\Enums\WebhookEventType;
use Modules\Platform\Services\OutboxService;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 积分发放、赠送、人工补偿、FEFO 消费与过期。
 *
 * 所有写操作都在事务内先锁定钱包行，再更新批次、钱包与不可变账本。
 */
class CreditService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly CreditLedgerService $ledger,
        private readonly OutboxService $outbox,
    ) {
    }

    /**
     * 发放积分，按来源与来源明细键保证幂等。
     *
     * @param  array{source_ref_type?: string, source_ref_id?: string, source_line_key?: string, valid_days?: int|null, expires_at?: Carbon|string|null, effective_at?: Carbon|string|null, idempotency_key?: string, description?: string|null, metadata?: array<string, mixed>|null}  $options
     */
    public function grant(
        Tenant $tenant,
        Product $product,
        int $credits,
        CreditSourceType $source,
        array $options = [],
    ): CreditLot {
        if ($credits <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '发放积分必须大于 0');
        }

        $wallet = $this->wallets->ensure($tenant, $product);
        $this->wallets->assertActive($wallet);

        $refType = (string) ($options['source_ref_type'] ?? $source->value);
        $refId = (string) ($options['source_ref_id'] ?? '');
        // 未显式提供来源明细键时视为独立发放，避免被来源幂等约束错误合并。
        $lineKey = (string) ($options['source_line_key'] ?? ('auto:' . bin2hex(random_bytes(8))));

        return DB::transaction(function () use ($wallet, $credits, $source, $options, $refType, $refId, $lineKey): CreditLot {
            $locked = Wallet::query()->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();
            $this->wallets->assertActive($locked);

            $existing = CreditLot::query()
                ->where('wallet_id', $locked->ulid)
                ->where('source_type', $source->value)
                ->where('source_ref_type', $refType)
                ->where('source_ref_id', $refId)
                ->where('source_line_key', $lineKey)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $effectiveAt = Carbon::parse($options['effective_at'] ?? now());
            $expiresAt = $options['expires_at'] ?? null;
            if ($expiresAt === null && isset($options['valid_days']) && (int) $options['valid_days'] > 0) {
                $expiresAt = $effectiveAt->copy()->addDays((int) $options['valid_days']);
            }

            $lot = CreditLot::query()->create([
                'lot_no' => 'LOT' . strtoupper(bin2hex(random_bytes(10))),
                'wallet_id' => $locked->ulid,
                'tenant_id' => $locked->tenant_id,
                'product_id' => $locked->product_id,
                'source_type' => $source->value,
                'source_ref_type' => $refType,
                'source_ref_id' => $refId,
                'source_line_key' => $lineKey,
                'granted_credits' => $credits,
                'remaining_credits' => $credits,
                'frozen_credits' => 0,
                'effective_at' => $effectiveAt,
                'expires_at' => $expiresAt === null ? null : Carbon::parse($expiresAt),
                'status' => $effectiveAt->isFuture() ? CreditLotStatus::PENDING->value : CreditLotStatus::ACTIVE->value,
                'metadata' => $options['metadata'] ?? null,
            ]);

            $locked->forceFill([
                'total_balance' => $locked->total_balance + $credits,
                'version' => $locked->version + 1,
            ])->save();

            $this->ledger->record($locked, LedgerEntryType::CREDIT_GRANT, $credits, 0, [
                'credit_lot_id' => $lot->ulid,
                'business_type' => $refType,
                'business_id' => $refId === '' ? null : $refId,
                'idempotency_key' => 'grant:' . $lot->ulid,
                'description' => $options['description'] ?? '积分发放',
                'metadata' => [
                    'source_type' => $source->value,
                    'credits' => $credits,
                ],
            ]);

            $this->outbox->record(
                WebhookEventType::WALLET_CREDITED->value,
                'credit_lot',
                $lot->ulid,
                $locked->product_id,
                $locked->tenant_id,
                [
                    'wallet_id' => $locked->ulid,
                    'credit_lot_id' => $lot->ulid,
                    'credits' => $credits,
                    'source_type' => $source->value,
                    'total_balance' => (int) $locked->total_balance,
                    'available_balance' => (int) $locked->total_balance - (int) $locked->frozen_balance,
                ],
            );

            return $lot;
        });
    }

    /**
     * 人工积分补偿（后台操作）。
     *
     * @param  array<string, mixed>  $options
     */
    public function compensate(Tenant $tenant, Product $product, int $credits, array $options = []): CreditLot
    {
        return $this->grant($tenant, $product, $credits, CreditSourceType::ADJUSTMENT, $options);
    }

    /**
     * FEFO 消费：优先扣减最早到期的可用批次。
     *
     * @param  array{idempotency_key?: string, business_type?: string, business_id?: string|null, description?: string|null}  $options
     * @return array{consumed: int, allocations: list<array{lot_id: string, credits: int}>, total_balance: int, available_balance: int}
     */
    public function consume(Tenant $tenant, Product $product, int $credits, array $options = []): array
    {
        if ($credits <= 0) {
            throw ApiException::make(ApiErrorCode::INVALID_ARGUMENT, '消费积分必须大于 0');
        }

        $wallet = $this->wallets->ensure($tenant, $product);
        $this->wallets->assertActive($wallet);

        return DB::transaction(function () use ($wallet, $credits, $options): array {
            $locked = Wallet::query()->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();
            $this->wallets->assertActive($locked);

            if ($locked->availableBalance() < $credits) {
                throw ApiException::make(ApiErrorCode::INSUFFICIENT_CREDITS, null, [
                    'available_credits' => $locked->availableBalance(),
                    'required_credits' => $credits,
                ]);
            }

            $lots = CreditLot::query()
                ->where('wallet_id', $locked->ulid)
                ->where('status', CreditLotStatus::ACTIVE->value)
                ->where('effective_at', '<=', now())
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->whereRaw('remaining_credits - frozen_credits > 0')
                ->orderByRaw('expires_at IS NULL, expires_at ASC, id ASC')
                ->lockForUpdate()
                ->get();

            $remaining = $credits;
            $allocations = [];

            foreach ($lots as $lot) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, $lot->availableCredits());
                if ($take <= 0) {
                    continue;
                }

                $lot->remaining_credits -= $take;
                if ($lot->remaining_credits <= 0 && $lot->frozen_credits <= 0) {
                    $lot->status = CreditLotStatus::DEPLETED->value;
                }
                $lot->save();

                $remaining -= $take;
                $allocations[] = ['lot_id' => $lot->ulid, 'credits' => $take];
            }

            if ($remaining > 0) {
                throw ApiException::make(ApiErrorCode::INSUFFICIENT_CREDITS, null, [
                    'available_credits' => $locked->availableBalance(),
                    'required_credits' => $credits,
                ]);
            }

            $locked->forceFill([
                'total_balance' => $locked->total_balance - $credits,
                'version' => $locked->version + 1,
            ])->save();

            $key = (string) ($options['idempotency_key'] ?? bin2hex(random_bytes(12)));

            foreach ($allocations as $index => $allocation) {
                $this->ledger->record($locked, LedgerEntryType::CONSUME, -$allocation['credits'], 0, [
                    'credit_lot_id' => $allocation['lot_id'],
                    'business_type' => $options['business_type'] ?? null,
                    'business_id' => $options['business_id'] ?? null,
                    'idempotency_key' => 'consume:' . $key . ':' . $index,
                    'description' => $options['description'] ?? '积分消费',
                    'metadata' => ['credits' => $allocation['credits']],
                ]);
            }

            return [
                'consumed' => $credits,
                'allocations' => $allocations,
                'total_balance' => $locked->total_balance,
                'available_balance' => $locked->availableBalance(),
            ];
        });
    }

    /**
     * 过期指定钱包中已到期批次的未冻结余额。
     */
    public function expireDue(Wallet $wallet): int
    {
        return DB::transaction(function () use ($wallet): int {
            $locked = Wallet::query()->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();

            $lots = CreditLot::query()
                ->where('wallet_id', $locked->ulid)
                ->where('status', CreditLotStatus::ACTIVE->value)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->whereRaw('remaining_credits - frozen_credits > 0')
                ->lockForUpdate()
                ->get();

            $totalExpired = 0;

            foreach ($lots as $lot) {
                $expired = $lot->availableCredits();
                if ($expired <= 0) {
                    continue;
                }

                $lot->remaining_credits -= $expired;
                if ($lot->remaining_credits <= 0) {
                    $lot->status = CreditLotStatus::EXPIRED->value;
                }
                $lot->save();

                $totalExpired += $expired;

                $this->ledger->record($locked, LedgerEntryType::EXPIRE, -$expired, 0, [
                    'credit_lot_id' => $lot->ulid,
                    'idempotency_key' => 'expire:' . $lot->ulid,
                    'description' => '积分批次过期',
                    'metadata' => ['expired_credits' => $expired],
                ]);
            }

            if ($totalExpired > 0) {
                $locked->forceFill([
                    'total_balance' => $locked->total_balance - $totalExpired,
                    'version' => $locked->version + 1,
                ])->save();
            }

            return $totalExpired;
        });
    }

    /**
     * 扫描并过期所有到期批次，供定时任务调用。
     */
    public function expireAll(): int
    {
        $walletIds = CreditLot::query()
            ->where('status', CreditLotStatus::ACTIVE->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->whereRaw('remaining_credits - frozen_credits > 0')
            ->distinct()
            ->pluck('wallet_id');

        $total = 0;

        foreach ($walletIds as $walletId) {
            $wallet = Wallet::query()->where('ulid', $walletId)->first();
            if ($wallet !== null) {
                $total += $this->expireDue($wallet);
            }
        }

        return $total;
    }
}
