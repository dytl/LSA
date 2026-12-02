<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Throwable;

class InfrastructureTest extends TestCase
{
    public function test_database_connection_is_available(): void
    {
        $result = DB::select('select 1 as ok');

        $this->assertSame(1, (int) $result[0]->ok);
        $this->assertSame('lsa_testing', DB::connection()->getDatabaseName());
    }

    public function test_application_timezone_is_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', now()->getTimezone()->getName());
    }

    public function test_redis_connection_is_available(): void
    {
        $this->ensureRedis();

        $this->assertTrue(true);
    }

    public function test_redis_cache_can_read_and_write(): void
    {
        $this->ensureRedis();

        $key = 'lsa:test:cache:'.uniqid('', true);

        Cache::store('redis')->put($key, ['value' => 1], 60);

        $this->assertSame(['value' => 1], Cache::store('redis')->get($key));

        Cache::store('redis')->forget($key);
    }

    public function test_nonce_set_nx_is_atomic(): void
    {
        $this->ensureRedis();

        $key = 'lsa:test:nonce:'.uniqid('', true);

        $first = Redis::connection()->set($key, '1', 'EX', 60, 'NX');
        $second = Redis::connection()->set($key, '1', 'EX', 60, 'NX');

        $this->assertTrue((bool) $first);
        $this->assertFalse((bool) $second);

        Redis::connection()->del($key);
    }

    private function ensureRedis(): void
    {
        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过 Redis 验证：'.$e->getMessage());
        }
    }
}
