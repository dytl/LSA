<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Metering 后台管理路由
|--------------------------------------------------------------------------
|
| 该文件会被 CatchAdmin 统一挂载到 /api 并应用后台认证中间件。
| 产品方预扣 / 用量 / 结算 API 请使用 routes/api_v1.php。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Metering\Http\Controllers\AiModelController;
use Modules\Metering\Http\Controllers\AiProviderController;
use Modules\Metering\Http\Controllers\CreditPricingRuleController;
use Modules\Metering\Http\Controllers\ModelPricingVersionController;
use Modules\Metering\Http\Controllers\PendingTopupController;
use Modules\Metering\Http\Controllers\ReservationController;
use Modules\Metering\Http\Controllers\SettlementController;
use Modules\Metering\Http\Controllers\UsageEventController;

// AI 供应商
Route::get('ai-providers', [AiProviderController::class, 'index']);
Route::post('ai-providers', [AiProviderController::class, 'store']);
Route::get('ai-providers/{provider}', [AiProviderController::class, 'show']);
Route::put('ai-providers/{provider}', [AiProviderController::class, 'update']);
Route::delete('ai-providers/{provider}', [AiProviderController::class, 'destroy']);

// AI 模型目录
Route::get('ai-models', [AiModelController::class, 'index']);
Route::post('ai-models', [AiModelController::class, 'store']);
Route::get('ai-models/{model}', [AiModelController::class, 'show']);
Route::put('ai-models/{model}', [AiModelController::class, 'update']);
Route::delete('ai-models/{model}', [AiModelController::class, 'destroy']);

// 模型成本价格版本
Route::get('model-pricing-versions', [ModelPricingVersionController::class, 'index']);
Route::post('model-pricing-versions', [ModelPricingVersionController::class, 'store']);
Route::get('model-pricing-versions/{pricingVersion}', [ModelPricingVersionController::class, 'show']);
Route::put('model-pricing-versions/{pricingVersion}', [ModelPricingVersionController::class, 'update']);
Route::delete('model-pricing-versions/{pricingVersion}', [ModelPricingVersionController::class, 'destroy']);

// 产品积分换算规则
Route::get('credit-pricing-rules', [CreditPricingRuleController::class, 'index']);
Route::post('credit-pricing-rules', [CreditPricingRuleController::class, 'store']);
Route::get('credit-pricing-rules/{pricingRule}', [CreditPricingRuleController::class, 'show']);
Route::put('credit-pricing-rules/{pricingRule}', [CreditPricingRuleController::class, 'update']);
Route::delete('credit-pricing-rules/{pricingRule}', [CreditPricingRuleController::class, 'destroy']);

// 预扣
Route::get('pending-topups', [PendingTopupController::class, 'index']);
Route::get('reservations', [ReservationController::class, 'index']);
Route::post('reservations/expire-scan', [ReservationController::class, 'expireScan']);
Route::get('reservations/{reservation}', [ReservationController::class, 'show']);
Route::post('reservations/{reservation}/release', [ReservationController::class, 'release']);

// 用量事件与结算
Route::get('usage-events', [UsageEventController::class, 'index']);
Route::get('usage-events/{event}', [UsageEventController::class, 'show']);
Route::get('settlements', [SettlementController::class, 'index']);
Route::get('settlements/{settlement}', [SettlementController::class, 'show']);
