<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tenants 后台管理路由
|--------------------------------------------------------------------------
|
| 该文件会被 CatchAdmin 统一挂载到 /api 并应用后台认证中间件。
| 产品方身份 API 请使用 routes/api_v1.php。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Tenants\Http\Controllers\LsaUserController;
use Modules\Tenants\Http\Controllers\ProductTenantController;
use Modules\Tenants\Http\Controllers\ProductUserMappingController;
use Modules\Tenants\Http\Controllers\TenantController;

Route::adminResource('tenants', TenantController::class);

Route::get('lsa-users', [LsaUserController::class, 'index']);
Route::get('lsa-users/{user}', [LsaUserController::class, 'show']);

Route::get('product-tenants', [ProductTenantController::class, 'index']);
Route::post('product-tenants', [ProductTenantController::class, 'store']);
Route::delete('product-tenants/{mapping}', [ProductTenantController::class, 'destroy']);

Route::get('product-user-mappings', [ProductUserMappingController::class, 'index']);
Route::post('product-user-mappings', [ProductUserMappingController::class, 'store']);
Route::delete('product-user-mappings/{mapping}', [ProductUserMappingController::class, 'destroy']);
