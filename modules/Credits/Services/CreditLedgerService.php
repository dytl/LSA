<?php

declare(strict_types=1);

namespace Modules\Credits\Services;

use Modules\Credits\Enums\LedgerEntryType;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\Wallet;

/**
 * 积分流水写入（只追加）。
 */
class CreditLedgerService
{
    /**
     * @param  array{credit_lot_id?: string|null, reservation_id?: string|null, reservation_allocation_id?: string|null, business_type?: string|null, business_id?: string|null, idempotency_key?: string, description?: string|null, metadata?: array<string, mixed>|null}  $options
     */
    public function record(
        Wallet $wallet,
        LedgerEntryType $type,
        int $balanceDelta,
        int $frozenDelta,
        array $options = [],
    ): CreditLedgerEntry {
        return CreditLedgerEntry::query()->create([
            'ledger_no' => 'LED' . strtoupper(bin2hex(random_bytes(10))),
            'wallet_id' => $wallet->ulid,
            'credit_lot_id' => $options['credit_lot_id'] ?? null,
            'reservation_id' => $options['reservation_id'] ?? null,
            'reservation_allocation_id' => $options['reservation_allocation_id'] ?? null,
            'tenant_id' => $wallet->tenant_id,
            'product_id' => $wallet->product_id,
            'entry_type' => $type->value,
            'balance_delta' => $balanceDelta,
            'frozen_delta' => $frozenDelta,
            'balance_after' => $wallet->total_balance,
            'frozen_after' => $wallet->frozen_balance,
            'business_type' => $options['business_type'] ?? null,
            'business_id' => $options['business_id'] ?? null,
            'idempotency_key' => $options['idempotency_key'] ?? ('led:' . bin2hex(random_bytes(12))),
            'description' => $options['description'] ?? null,
            'metadata' => $options['metadata'] ?? null,
        ]);
    }
}
