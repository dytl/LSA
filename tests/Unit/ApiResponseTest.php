<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ApiErrorCode;
use App\Support\ApiResponse;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_response_structure(): void
    {
        $response = ApiResponse::success(['foo' => 'bar']);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame('OK', $payload['code']);
        $this->assertSame('success', $payload['message']);
        $this->assertSame(['foo' => 'bar'], $payload['data']);
        $this->assertStringStartsWith('req_', $payload['request_id']);
    }

    public function test_fail_response_uses_error_code_and_status(): void
    {
        $response = ApiResponse::fail(
            ApiErrorCode::INSUFFICIENT_CREDITS,
            null,
            ['available_credits' => 80, 'required_credits' => 100],
        );
        $payload = $response->getData(true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertSame('INSUFFICIENT_CREDITS', $payload['code']);
        $this->assertSame('可用积分不足', $payload['message']);
        $this->assertSame(80, $payload['data']['available_credits']);
    }

    public function test_created_response_returns_201(): void
    {
        $response = ApiResponse::created();

        $this->assertSame(201, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['success']);
    }
}
