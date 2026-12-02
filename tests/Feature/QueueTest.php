<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Throwable;

class QueueProbeJob implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public static int $handled = 0;

    public function handle(): void
    {
        static::$handled++;
    }
}

class QueueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过队列验证：' . $e->getMessage());
        }

        config(['queue.default' => 'redis']);
    }

    public function test_redis_queue_can_dispatch_and_process_job(): void
    {
        QueueProbeJob::$handled = 0;

        QueueProbeJob::dispatch()->onQueue('lsa-test');

        $this->artisan('queue:work', ['--once' => true, '--queue' => 'lsa-test'])
            ->assertSuccessful();

        $this->assertSame(1, QueueProbeJob::$handled);
    }
}
