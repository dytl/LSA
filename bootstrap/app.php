<?php

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use App\Support\ApiResponse;
use Catch\Support\HttpKernel;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api_v1.php',
        apiPrefix: 'api/v1',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'lsa.hmac' => \Modules\Products\Http\Middleware\AuthenticateProduct::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // 基础维护任务；LSA 业务定时任务（批次过期、订阅到期、预扣超时、Outbox 等）在后续阶段接入。
        $schedule->command('auth:clear-resets')->daily()->at('03:10');

        // 积分批次过期：只过期未冻结余额。
        $schedule->call(static function (): void {
            app(\Modules\Credits\Services\CreditService::class)->expireAll();
        })->daily()->at('02:00');

        // Outbox Webhook 投递：异步发送，失败按指数退避重试。
        $schedule->command('lsa:outbox:dispatch')->everyMinute()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 仅接管 /api/v1 产品 API，后台管理接口继续使用 CatchAdmin 默认处理。
        $isLsaApi = static fn (Request $request): bool => $request->is('api/v1') || $request->is('api/v1/*');

        $exceptions->render(function (ApiException $e, Request $request) use ($isLsaApi) {
            if (! $isLsaApi($request)) {
                return null;
            }

            return ApiResponse::fail($e->errorCode, $e->getMessage(), $e->data)
                ->withHeaders($e->headers);
        });

        $exceptions->render(function (ValidationException $e, Request $request) use ($isLsaApi) {
            if (! $isLsaApi($request)) {
                return null;
            }

            return ApiResponse::fail(ApiErrorCode::INVALID_ARGUMENT, null, ['errors' => $e->errors()]);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isLsaApi) {
            if (! $isLsaApi($request)) {
                return null;
            }

            return ApiResponse::fail(ApiErrorCode::UNAUTHENTICATED);
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isLsaApi) {
            if (! $isLsaApi($request)) {
                return null;
            }

            // 交由框架或更具体的处理器处理的异常。
            if ($e instanceof HttpExceptionInterface
                || $e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof ApiException) {
                return null;
            }

            Log::channel('lsa')->error('LSA API 未捕获异常', [
                'exception' => $e,
                'path' => $request->path(),
                'request_id' => $request->attributes->get('lsa_request_id'),
            ]);

            $data = config('app.debug')
                ? ['exception' => $e::class, 'message' => $e->getMessage()]
                : null;

            return ApiResponse::fail(ApiErrorCode::INTERNAL_ERROR, null, $data);
        });
    })->create();

// 接管自带的 Http Kernel
// 这个接管类不会带来任何影响，只是忽略了 terminating 异常，可以从日志查看[terminating log]
if (class_exists(HttpKernel::class)) {
    $app->singleton(Kernel::class, HttpKernel::class);
}

return $app;
