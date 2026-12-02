<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\Api\EntitlementApiController;
use Modules\Billing\Http\Controllers\Api\PlanApiController;
use Modules\Billing\Http\Controllers\Api\SubscriptionApiController;
use Modules\Commerce\Http\Controllers\Api\OrderApiController;
use Modules\Commerce\Http\Controllers\Api\PaymentCallbackController;
use Modules\Credits\Http\Controllers\Api\WalletApiController;
use Modules\Metering\Http\Controllers\Api\ReservationApiController;
use Modules\Metering\Http\Controllers\Api\SettlementApiController;
use Modules\Metering\Http\Controllers\Api\UsageEventApiController;
use Modules\Tenants\Http\Controllers\Api\TenantApiController;
use Modules\Tenants\Http\Controllers\Api\UserMappingApiController;

/*
|--------------------------------------------------------------------------
| LSA 产品 API（/api/v1）
|--------------------------------------------------------------------------
|
| 仅供产品服务端通过 HMAC 认证调用。
| 该路由组独立于 CatchAdmin 后台模块路由（/api，后台登录中间件），
| HMAC 认证中间件在阶段 2 接入。
|
*/

Route::get('ping', HealthController::class)->name('lsa.v1.ping');

// 支付渠道回调：公开路由，按渠道签名校验，不使用产品 HMAC。
Route::post('payments/callbacks/{provider}', PaymentCallbackController::class)
    ->name('lsa.v1.payments.callback');

Route::middleware('lsa.hmac')->group(function () {
    // 身份与租户映射（注意：by-external-id 必须在 {tenant} 之前注册）
    Route::post('tenants', [TenantApiController::class, 'store'])->name('lsa.v1.tenants.store');
    Route::get('tenants/by-external-id/{externalTenantId}', [TenantApiController::class, 'showByExternalId'])
        ->name('lsa.v1.tenants.show-by-external-id');
    Route::get('tenants/{tenant}', [TenantApiController::class, 'show'])->name('lsa.v1.tenants.show');

    Route::post('identity/user-mappings', [UserMappingApiController::class, 'store'])
        ->name('lsa.v1.user-mappings.store');
    Route::get('identity/user-mappings/by-external-id/{externalUserId}', [UserMappingApiController::class, 'showByExternalId'])
        ->name('lsa.v1.user-mappings.show-by-external-id');

    // 套餐、订阅与权益
    Route::get('products/current/plans', [PlanApiController::class, 'current'])->name('lsa.v1.plans.current');
    Route::get('tenants/{tenant}/subscription', [SubscriptionApiController::class, 'show'])->name('lsa.v1.subscription.show');
    Route::get('tenants/{tenant}/entitlements', [EntitlementApiController::class, 'index'])->name('lsa.v1.entitlements.index');
    Route::post('entitlements/check', [EntitlementApiController::class, 'check'])->name('lsa.v1.entitlements.check');

    // 积分钱包与批次
    Route::get('tenants/{tenant}/wallet', [WalletApiController::class, 'show'])->name('lsa.v1.wallet.show');
    Route::get('tenants/{tenant}/wallet/lots', [WalletApiController::class, 'lots'])->name('lsa.v1.wallet.lots');

    // 积分预扣
    Route::post('credits/reservations', [ReservationApiController::class, 'store'])->name('lsa.v1.reservations.store');
    Route::get('credits/reservations/{reservation}', [ReservationApiController::class, 'show'])->name('lsa.v1.reservations.show');
    Route::post('credits/reservations/{reservation}/release', [ReservationApiController::class, 'release'])
        ->name('lsa.v1.reservations.release');
    Route::post('credits/reservations/{reservation}/top-up', [ReservationApiController::class, 'topUp'])
        ->name('lsa.v1.reservations.top-up');
    Route::post('credits/reservations/{reservation}/settle', [SettlementApiController::class, 'settle'])
        ->name('lsa.v1.reservations.settle');

    // 用量事件
    Route::post('usage/events', [UsageEventApiController::class, 'store'])->name('lsa.v1.usage.events.store');
    Route::get('usage/requests/{requestId}', [UsageEventApiController::class, 'showByRequest'])
        ->name('lsa.v1.usage.requests.show');

    // 结算
    Route::get('settlements/{settlement}', [SettlementApiController::class, 'show'])->name('lsa.v1.settlements.show');

    // 订单与支付
    Route::post('orders', [OrderApiController::class, 'store'])->name('lsa.v1.orders.store');
    Route::get('orders/{order}', [OrderApiController::class, 'show'])->name('lsa.v1.orders.show');
    Route::post('orders/{order}/payment', [OrderApiController::class, 'payment'])->name('lsa.v1.orders.payment');
    Route::get('orders/{order}/recharge-result', [OrderApiController::class, 'rechargeResult'])
        ->name('lsa.v1.orders.recharge-result');
});
