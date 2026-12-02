<?php

declare(strict_types=1);

namespace Modules\Products\Http\Middleware;

use App\Enums\ApiErrorCode;
use App\Exceptions\ApiException;
use Catch\Enums\Status;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Modules\Products\Enums\CredentialStatus;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Support\RequestSignature;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * 产品 API HMAC-SHA256 认证。
 *
 * 校验顺序：请求头完整性 → 时间戳窗口 → 凭证状态 → Secret 解密 → 签名 → Nonce 防重放。
 * 认证成功后通过 request attributes 暴露 lsa_product / lsa_credential 供后续业务使用。
 */
class AuthenticateProduct
{
    private const int TIMESTAMP_WINDOW = 300;

    private const int NONCE_TTL = 600;

    public function handle(Request $request, Closure $next): Response
    {
        $keyId = trim((string) $request->header('X-LSA-Key-Id', ''));
        $timestamp = trim((string) $request->header('X-LSA-Timestamp', ''));
        $nonce = trim((string) $request->header('X-LSA-Nonce', ''));
        $signature = strtolower(trim((string) $request->header('X-LSA-Signature', '')));
        $authorization = strtolower(trim((string) $request->header('Authorization', '')));

        if ($keyId === '' || $timestamp === '' || $nonce === '' || $signature === ''
            || ! str_starts_with($authorization, 'lsa-hmac')) {
            $this->reject($request, 'missing_credentials', $keyId);
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::TIMESTAMP_WINDOW) {
            $this->reject($request, 'timestamp_out_of_window', $keyId);
        }

        if (preg_match('/^[A-Za-z0-9._:\-]{8,128}$/', $nonce) !== 1) {
            $this->reject($request, 'invalid_nonce', $keyId);
        }

        $credential = ProductCredential::query()
            ->with('product')
            ->where('key_id', $keyId)
            ->first();

        if (! $credential) {
            $this->reject($request, 'unknown_key_id', $keyId);
        }

        if (! $credential->product || $credential->product->status !== Status::Enable->value) {
            $this->logFailure($request, 'product_disabled', $keyId);
            throw ApiException::make(ApiErrorCode::PRODUCT_DISABLED);
        }

        $this->assertCredentialUsable($request, $credential);

        try {
            $secret = Crypt::decryptString($credential->secret_encrypted);
        } catch (Throwable $e) {
            Log::channel('security')->error('LSA 凭证 Secret 解密失败', [
                'key_id' => $keyId,
                'credential_id' => $credential->ulid,
                'exception' => $e,
            ]);
            $this->reject($request, 'secret_decrypt_failed', $keyId);
        }

        $canonical = RequestSignature::canonical(
            $request->getMethod(),
            $request->getPathInfo(),
            $request->getQueryString(),
            $timestamp,
            $nonce,
            $request->getContent(),
        );

        if (! hash_equals(RequestSignature::sign($secret, $canonical), $signature)) {
            $this->reject($request, 'signature_mismatch', $keyId);
        }

        if (! $this->consumeNonce($request, $credential, $nonce)) {
            $this->reject($request, 'nonce_replayed', $keyId);
        }

        $request->attributes->set('lsa_product', $credential->product);
        $request->attributes->set('lsa_credential', $credential);

        $this->touchLastUsed($credential);

        Log::channel('security')->info('LSA 产品认证成功', [
            'key_id' => $keyId,
            'product_id' => $credential->product->ulid,
            'environment' => $credential->environment,
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'ip' => $request->ip(),
            'request_id' => $request->attributes->get('lsa_request_id'),
        ]);

        return $next($request);
    }

    private function assertCredentialUsable(Request $request, ProductCredential $credential): void
    {
        $status = CredentialStatus::tryFrom($credential->status);

        if ($credential->expires_at !== null && $credential->expires_at->isPast()) {
            $this->logFailure($request, 'credential_expired', $credential->key_id);
            throw ApiException::make(ApiErrorCode::CREDENTIAL_EXPIRED);
        }

        if ($status === CredentialStatus::EXPIRED) {
            $this->logFailure($request, 'credential_expired', $credential->key_id);
            throw ApiException::make(ApiErrorCode::CREDENTIAL_EXPIRED);
        }

        if ($status === null || ! $status->isUsable()) {
            $this->logFailure($request, 'credential_' . strtolower((string) $credential->status), $credential->key_id);
            throw ApiException::make(ApiErrorCode::CREDENTIAL_REVOKED);
        }

        if ($credential->valid_from !== null && $credential->valid_from->isFuture()) {
            $this->reject($request, 'credential_not_yet_valid', $credential->key_id);
        }
    }

    /**
     * Redis SET NX 原子写入，保证同一 key_id + nonce 在窗口内只被消费一次。
     */
    private function consumeNonce(Request $request, ProductCredential $credential, string $nonce): bool
    {
        $key = sprintf('lsa:auth:nonce:%s:%s', $credential->key_id, hash('sha256', $nonce));

        try {
            return (bool) Redis::connection()->set($key, '1', 'EX', self::NONCE_TTL, 'NX');
        } catch (Throwable $e) {
            Log::channel('security')->error('LSA Nonce 存储不可用', [
                'key_id' => $credential->key_id,
                'exception' => $e,
            ]);
            throw ApiException::make(ApiErrorCode::SERVICE_UNAVAILABLE);
        }
    }

    private function touchLastUsed(ProductCredential $credential): void
    {
        if ($credential->last_used_at !== null && $credential->last_used_at->gt(now()->subSeconds(60))) {
            return;
        }

        $credential->forceFill(['last_used_at' => now()])->saveQuietly();
    }

    private function reject(Request $request, string $reason, string $keyId = ''): never
    {
        $this->logFailure($request, $reason, $keyId);

        throw ApiException::make(ApiErrorCode::UNAUTHENTICATED);
    }

    private function logFailure(Request $request, string $reason, string $keyId = ''): void
    {
        Log::channel('security')->warning('LSA 产品认证失败', [
            'reason' => $reason,
            'key_id' => $keyId,
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'ip' => $request->ip(),
            'request_id' => $request->attributes->get('lsa_request_id'),
        ]);
    }
}
