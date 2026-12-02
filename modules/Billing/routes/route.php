<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Billing 后台管理路由
|--------------------------------------------------------------------------
|
| 该文件会被 CatchAdmin 统一挂载到 /api 并应用后台认证中间件。
| 产品方订阅/权益 API 请使用 routes/api_v1.php。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\EntitlementController;
use Modules\Billing\Http\Controllers\PlanController;
use Modules\Billing\Http\Controllers\SubscriptionController;

Route::adminResource('plans', PlanController::class);
Route::adminResource('entitlements', EntitlementController::class);

Route::get('subscriptions', [SubscriptionController::class, 'index']);
Route::get('subscriptions/{subscription}', [SubscriptionController::class, 'show']);
Route::post('subscriptions/{subscription}/activate', [SubscriptionController::class, 'activate']);
Route::post('subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew']);
Route::post('subscriptions/{subscription}/pause', [SubscriptionController::class, 'pause']);
Route::post('subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel']);
