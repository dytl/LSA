<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * 产品 API 健康检查，用于验证统一响应层与 /api/v1 路由组。
 */
final class HealthController
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'service' => 'lsa',
            'status' => 'ok',
            'time' => now()->toIso8601String(),
        ]);
    }
}
