<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Platform 后台管理路由
|--------------------------------------------------------------------------
|
| 挂载到 /api 并应用后台认证中间件。
|
*/

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\AuditLogController;
use Modules\Platform\Http\Controllers\OutboxEventController;
use Modules\Platform\Http\Controllers\StatisticsController;
use Modules\Platform\Http\Controllers\WebhookDeliveryController;
use Modules\Platform\Http\Controllers\WebhookEndpointController;

// Webhook 回调配置
Route::get('webhook-endpoints', [WebhookEndpointController::class, 'index']);
Route::post('webhook-endpoints', [WebhookEndpointController::class, 'store']);
Route::get('webhook-endpoints/{webhookEndpoint}', [WebhookEndpointController::class, 'show']);
Route::put('webhook-endpoints/{webhookEndpoint}', [WebhookEndpointController::class, 'update']);
Route::delete('webhook-endpoints/{webhookEndpoint}', [WebhookEndpointController::class, 'destroy']);

// Webhook 投递日志与重试
Route::get('webhook-deliveries', [WebhookDeliveryController::class, 'index']);
Route::get('webhook-deliveries/{webhookDelivery}', [WebhookDeliveryController::class, 'show']);
Route::post('webhook-deliveries/{webhookDelivery}/retry', [WebhookDeliveryController::class, 'retry']);

// Outbox 事件
Route::get('outbox-events', [OutboxEventController::class, 'index']);
Route::get('outbox-events/{outboxEvent}', [OutboxEventController::class, 'show']);

// 审计日志
Route::get('audit-logs', [AuditLogController::class, 'index']);
Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show']);

// 运营统计
Route::get('statistics/overview', [StatisticsController::class, 'overview']);
