<?php

declare(strict_types=1);

namespace Modules\Credits\Services;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Credits\Enums\WalletStatus;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Models\WalletGroup;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 钱包创建与查询。
 *
 * V1 钱包唯一范围为 tenant_id + product_id。
 */
class WalletService
{
    public function ensure(Tenant $tenant, Product $product): Wallet
    {
        $wallet = $this->find($tenant, $product);
        if ($wallet !== null) {
            return $wallet;
        }

        try {
            return DB::transaction(function () use ($tenant, $product): Wallet {
                $group = WalletGroup::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->ulid,
                        'scope_type' => 'PRODUCT',
                        'scope_product_id' => $product->ulid,
                    ],
                    [
                        'group_code' => 'product:' . $product->ulid,
                        'status' => 1,
                    ],
                );

                return Wallet::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->ulid,
                        'product_id' => $product->ulid,
                    ],
                    [
                        'wallet_group_id' => $group->ulid,
                        'status' => WalletStatus::ACTIVE->value,
                    ],
                );
            });
        } catch (UniqueConstraintViolationException $e) {
            $wallet = $this->find($tenant, $product);
            if ($wallet !== null) {
                return $wallet;
            }

            throw $e;
        }
    }

    public function find(Tenant $tenant, Product $product): ?Wallet
    {
        return Wallet::query()
            ->where('tenant_id', $tenant->ulid)
            ->where('product_id', $product->ulid)
            ->first();
    }

    public function assertActive(Wallet $wallet): void
    {
        if ($wallet->status !== WalletStatus::ACTIVE->value) {
            throw ApiException::make(ApiErrorCode::WALLET_DISABLED);
        }
    }
}
