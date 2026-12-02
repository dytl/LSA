<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use RuntimeException;

/**
 * LSA 产品 API 业务异常。
 *
 * 抛出后由 bootstrap/app.php 中的异常渲染器转换为统一响应结构。
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $data
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly ApiErrorCode $errorCode,
        ?string $message = null,
        public readonly ?array $data = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($message ?? $errorCode->message());
    }

    /**
     * 响应 HTTP 状态码。
     */
    public function status(): int
    {
        return $this->errorCode->status();
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function make(ApiErrorCode $code, ?string $message = null, ?array $data = null): self
    {
        return new self($code, $message, $data);
    }
}
