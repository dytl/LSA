<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Commerce 后台管理路由
|--------------------------------------------------------------------------
|
| 挂载到 /api 并应用后台认证中间件。
| 产品方下单与支付 API 请使用 routes/api_v1.php。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Commerce\Http\Controllers\CreditPackageController;
use Modules\Commerce\Http\Controllers\OrderController;
use Modules\Commerce\Http\Controllers\RefundController;

// 充值积分商品
Route::get('credit-packages', [CreditPackageController::class, 'index']);
Route::post('credit-packages', [CreditPackageController::class, 'store']);
Route::get('credit-packages/{creditPackage}', [CreditPackageController::class, 'show']);
Route::put('credit-packages/{creditPackage}', [CreditPackageController::class, 'update']);
Route::delete('credit-packages/{creditPackage}', [CreditPackageController::class, 'destroy']);

// 订单
Route::get('orders', [OrderController::class, 'index']);
Route::get('orders/{order}', [OrderController::class, 'show']);

// 退款
Route::get('refunds', [RefundController::class, 'index']);
Route::post('refunds', [RefundController::class, 'store']);
Route::get('refunds/{refund}', [RefundController::class, 'show']);
