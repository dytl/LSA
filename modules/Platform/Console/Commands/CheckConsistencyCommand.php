<?php

declare(strict_types=1);

namespace Modules\Platform\Console\Commands;

use Illuminate\Console\Command;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;

/**
 * 账务一致性检查。
 *
 * 校验每个钱包的余额、冻结额与积分批次、不可变流水是否一致。
 * 只读，不修改任何数据。
 */
class CheckConsistencyCommand extends Command
{
    protected $signature = 'lsa:consistency:check';

    protected $description = '检查 LSA 钱包余额与积分批次、流水是否一致';

    public function handle(): int
    {
        $issues = [];

        Wallet::query()->orderBy('id')->chunk(200, function ($wallets) use (&$issues): void {
            foreach ($wallets as $wallet) {
                $lotTotal = (int) CreditLot::query()->where('wallet_id', $wallet->ulid)->sum('remaining_credits');
                $lotFrozen = (int) CreditLot::query()->where('wallet_id', $wallet->ulid)->sum('frozen_credits');
                $ledgerBalance = (int) CreditLedgerEntry::query()->where('wallet_id', $wallet->ulid)->sum('balance_delta');
                $ledgerFrozen = (int) CreditLedgerEntry::query()->where('wallet_id', $wallet->ulid)->sum('frozen_delta');

                $checks = [
                    'total_balance_vs_lots' => [(int) $wallet->total_balance, $lotTotal],
                    'frozen_balance_vs_lots' => [(int) $wallet->frozen_balance, $lotFrozen],
                    'total_balance_vs_ledger' => [(int) $wallet->total_balance, $ledgerBalance],
                    'frozen_balance_vs_ledger' => [(int) $wallet->frozen_balance, $ledgerFrozen],
                ];

                foreach ($checks as $check => [$expected, $actual]) {
                    if ($expected !== $actual) {
                        $issues[] = [
                            'wallet' => $wallet->ulid,
                            'check' => $check,
                            'expected' => $expected,
                            'actual' => $actual,
                        ];
                    }
                }
            }
        });

        if ($issues === []) {
            $this->info('账务一致性检查通过');

            return self::SUCCESS;
        }

        $this->error('发现 ' . count($issues) . ' 项不一致');

        $this->table(
            ['钱包', '检查项', '期望值', '实际值'],
            array_map(static fn (array $issue): array => array_values($issue), $issues),
        );

        return self::FAILURE;
    }
}
