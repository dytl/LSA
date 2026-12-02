<?php

declare(strict_types=1);

namespace Modules\Credits\Http\Controllers;

use Catch\Base\CatchController;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Credits\Enums\CreditSourceType;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\CreditLot;
use Modules\Credits\Models\Wallet;
use Modules\Credits\Services\CreditService;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 积分后台管理：钱包、批次、流水与人工补偿。
 */
class CreditAdminController extends CatchController
{
    public function __construct(private readonly CreditService $credits)
    {
    }

    public function wallets(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return Wallet::query()
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function wallet(Wallet $wallet): Wallet
    {
        return $wallet;
    }

    public function lots(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return CreditLot::query()
            ->when($request->filled('wallet_id'), fn ($query) => $query->where('wallet_id', $request->input('wallet_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('source_type'), fn ($query) => $query->where('source_type', $request->input('source_type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    public function lot(CreditLot $lot): CreditLot
    {
        return $lot;
    }

    public function ledger(Request $request): LengthAwarePaginator
    {
        $limit = min(max((int) $request->input('limit', 15), 1), 100);

        return CreditLedgerEntry::query()
            ->when($request->filled('wallet_id'), fn ($query) => $query->where('wallet_id', $request->input('wallet_id')))
            ->when($request->filled('tenant_id'), fn ($query) => $query->where('tenant_id', $request->input('tenant_id')))
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->input('product_id')))
            ->when($request->filled('entry_type'), fn ($query) => $query->where('entry_type', $request->input('entry_type')))
            ->orderByDesc('id')
            ->paginate($limit);
    }

    /**
     * 人工充值 / 赠送 / 补偿入账。
     */
    public function grant(Request $request): CreditLot
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'size:26', Rule::exists('tenants', 'ulid')],
            'product_id' => ['required', 'string', 'size:26', Rule::exists('products', 'ulid')],
            'credits' => ['required', 'integer', 'min:1'],
            'source_type' => ['sometimes', 'string', Rule::in(['RECHARGE', 'GIFT', 'ADJUSTMENT'])],
            'valid_days' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'idempotency_key' => ['sometimes', 'string', 'max:120'],
        ]);

        $tenant = Tenant::query()->where('ulid', $data['tenant_id'])->firstOrFail();
        $product = Product::query()->where('ulid', $data['product_id'])->firstOrFail();

        return $this->credits->grant(
            $tenant,
            $product,
            (int) $data['credits'],
            CreditSourceType::from($data['source_type'] ?? CreditSourceType::ADJUSTMENT->value),
            [
                'valid_days' => $data['valid_days'] ?? null,
                'description' => $data['description'] ?? null,
                'source_ref_type' => 'MANUAL_GRANT',
                'source_ref_id' => $data['idempotency_key'] ?? '',
                'source_line_key' => 'manual',
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ],
        );
    }

    /**
     * 立即执行一次过期扫描。
     */
    public function expire(): array
    {
        $expired = $this->credits->expireAll();

        return ['expired_credits' => $expired];
    }
}
