<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Products 后台管理路由
|--------------------------------------------------------------------------
|
| 该文件会被 CatchAdmin 统一挂载到 /api 并应用后台认证中间件。
| 产品方 API 请使用 routes/api_v1.php。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Products\Http\Controllers\ProductController;
use Modules\Products\Http\Controllers\ProductCredentialController;

Route::adminResource('products', ProductController::class);

Route::prefix('products/{product}')->group(function () {
    Route::get('credentials', [ProductCredentialController::class, 'index']);
    Route::post('credentials', [ProductCredentialController::class, 'store']);
    Route::post('credentials/{credential}/rotate', [ProductCredentialController::class, 'rotate']);
    Route::post('credentials/{credential}/disable', [ProductCredentialController::class, 'disable']);
    Route::post('credentials/{credential}/revoke', [ProductCredentialController::class, 'revoke']);
});
