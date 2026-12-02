<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Modules\Billing\Enums\SubscriptionStatus;
use Modules\Billing\Models\Subscription;
use Modules\Commerce\Enums\OrderStatus;
use Modules\Commerce\Enums\RefundStatus;
use Modules\Commerce\Models\Order;
use Modules\Commerce\Models\Refund;
use Modules\Credits\Models\CreditLedgerEntry;
use Modules\Credits\Models\Wallet;
use Modules\Metering\Enums\ReservationStatus;
use Modules\Metering\Enums\SettlementStatus;
use Modules\Metering\Models\CreditReservation;
use Modules\Metering\Models\Settlement;
use Modules\Platform\Enums\DeliveryStatus;
use Modules\Platform\Models\WebhookDelivery;
use Modules\Platform\Models\WebhookEndpoint;
use Modules\Products\Models\Product;
use Modules\Tenants\Models\Tenant;

/**
 * 后台运营统计（只读聚合，不改账务）。
 */
class StatisticsService
{
    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $today = now()->startOfDay();

        $totalBalance = (int) Wallet::query()->sum('total_balance');
        $frozenBalance = (int) Wallet::query()->sum('frozen_balance');

        return [
            'products' => [
                'total' => Product::query()->count(),
                'active' => Product::query()->where('status', 1)->count(),
            ],
            'tenants' => [
                'total' => Tenant::query()->count(),
                'active' => Tenant::query()->where('status', 1)->count(),
            ],
            'subscriptions' => [
                'active' => Subscription::query()
                    ->where('status', SubscriptionStatus::ACTIVE->value)
                    ->count(),
            ],
            'wallets' => [
                'count' => Wallet::query()->count(),
                'total_balance' => $totalBalance,
                'frozen_balance' => $frozenBalance,
                'available_balance' => $totalBalance - $frozenBalance,
            ],
            'orders' => [
                'pending_payment' => Order::query()->where('status', OrderStatus::PENDING_PAYMENT->value)->count(),
                'fulfilled' => Order::query()->where('status', OrderStatus::FULFILLED->value)->count(),
                'refunded' => Order::query()->where('status', OrderStatus::REFUNDED->value)->count(),
                'refunded_amount_minor' => (int) Refund::query()
                    ->where('status', RefundStatus::SUCCEEDED->value)
                    ->sum('amount_minor'),
            ],
            'reservations' => [
                'reserved' => CreditReservation::query()->where('status', ReservationStatus::RESERVED->value)->count(),
                'awaiting_topup' => CreditReservation::query()->where('status', ReservationStatus::AWAITING_TOPUP->value)->count(),
                'review_required' => CreditReservation::query()->where('status', ReservationStatus::REVIEW_REQUIRED->value)->count(),
            ],
            'settlements' => [
                'today_count' => Settlement::query()->where('settled_at', '>=', $today)->count(),
                'today_actual_credits' => (int) Settlement::query()
                    ->where('status', SettlementStatus::SETTLED->value)
                    ->where('settled_at', '>=', $today)
                    ->sum('actual_credits'),
            ],
            'credits' => [
                'today_granted' => (int) CreditLedgerEntry::query()
                    ->where('entry_type', 'CREDIT_GRANT')
                    ->where('created_at', '>=', $today)
                    ->sum('balance_delta'),
                'today_consumed' => abs((int) CreditLedgerEntry::query()
                    ->where('entry_type', 'CONSUME')
                    ->where('created_at', '>=', $today)
                    ->sum('balance_delta')),
            ],
            'webhooks' => [
                'active_endpoints' => WebhookEndpoint::query()->where('status', 1)->count(),
                'failed_deliveries' => WebhookDelivery::query()->where('status', DeliveryStatus::FAILED->value)->count(),
            ],
        ];
    }
}
