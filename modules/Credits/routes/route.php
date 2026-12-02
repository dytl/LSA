<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Credits 后台管理路由
|--------------------------------------------------------------------------
|
| 该文件会被 CatchAdmin 统一挂载到 /api 并应用后台认证中间件。
| 产品方钱包 API 请使用 routes/api_v1.php。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Credits\Http\Controllers\CreditAdminController;

Route::get('credits/wallets', [CreditAdminController::class, 'wallets']);
Route::get('credits/wallets/{wallet}', [CreditAdminController::class, 'wallet']);

Route::get('credits/lots', [CreditAdminController::class, 'lots']);
Route::get('credits/lots/{lot}', [CreditAdminController::class, 'lot']);

Route::get('credits/ledger', [CreditAdminController::class, 'ledger']);

Route::post('credits/grant', [CreditAdminController::class, 'grant']);
Route::post('credits/expire', [CreditAdminController::class, 'expire']);
