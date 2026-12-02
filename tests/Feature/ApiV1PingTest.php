<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class ApiV1PingTest extends TestCase
{
    public function test_ping_returns_unified_response(): void
    {
        $response = $this->getJson('/api/v1/ping');

        $response->assertOk();
        $response->assertJsonStructure(['success', 'code', 'message', 'data', 'request_id']);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('code', 'OK');
        $response->assertJsonPath('data.status', 'ok');
    }
}
