<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ApiErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * LSA 产品 API 统一响应构造器。
 *
 * 成功：{success: true,  code: "OK", message, data, request_id}
 * 失败：{success: false, code: <错误码>, message, data, request_id}
 *
 * 该响应层仅用于 /api/v1 产品 API；后台管理接口继续使用 CatchAdmin 响应结构。
 */
final class ApiResponse
{
    public const string SUCCESS_CODE = 'OK';

    /**
     * 成功响应。
     */
    public static function success(mixed $data = null, string $message = 'success', int $status = 200): JsonResponse
    {
        return self::make(true, self::SUCCESS_CODE, $message, $data, $status);
    }

    /**
     * 资源创建成功（HTTP 201）。
     */
    public static function created(mixed $data = null, string $message = 'created'): JsonResponse
    {
        return self::success($data, $message, 201);
    }

    /**
     * 已受理（HTTP 202）。
     */
    public static function accepted(mixed $data = null, string $message = 'accepted'): JsonResponse
    {
        return self::success($data, $message, 202);
    }

    /**
     * 失败响应。
     *
     * @param  array<string, mixed>|null  $data
     */
    public static function fail(
        ApiErrorCode $code,
        ?string $message = null,
        ?array $data = null,
        ?int $status = null,
    ): JsonResponse {
        return self::make(
            false,
            $code->value,
            $message ?? $code->message(),
            $data,
            $status ?? $code->status(),
        );
    }

    private static function make(bool $success, string $code, string $message, mixed $data, int $status): JsonResponse
    {
        return response()->json([
            'success' => $success,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'request_id' => self::requestId(),
        ], $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 解析或生成请求追踪 ID（同一次请求内保持一致）。
     */
    private static function requestId(): string
    {
        if (! app()->bound('request')) {
            return self::newRequestId();
        }

        $request = app('request');

        $cached = $request->attributes->get('lsa_request_id');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $header = $request->headers->get('X-Request-Id');
        $requestId = is_string($header) && preg_match('/^[A-Za-z0-9_.\-]{8,64}$/', $header) === 1
            ? $header
            : self::newRequestId();

        $request->attributes->set('lsa_request_id', $requestId);

        return $requestId;
    }

    private static function newRequestId(): string
    {
        return 'req_' . (string) Str::ulid();
    }
}
