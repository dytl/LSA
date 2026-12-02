<?php

declare(strict_types=1);

namespace Modules\Products\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Products\Enums\CredentialEnvironment;
use Modules\Products\Enums\CredentialStatus;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Random\RandomException;

/**
 * 产品凭证生命周期管理。
 */
class ProductCredentialService
{
    /**
     * 创建凭证，Secret 明文仅在本方法返回值中出现一次。
     *
     * @param  array{environment?: string, scopes?: list<string>, expires_at?: mixed, valid_from?: mixed, rotated_from_id?: string|null}  $attributes
     * @return array{credential: ProductCredential, secret: string}
     *
     * @throws RandomException
     */
    public function issue(Product $product, array $attributes = []): array
    {
        $environment = $attributes['environment'] ?? CredentialEnvironment::LIVE->value;
        $secret = bin2hex(random_bytes(32));

        $credential = $product->credentials()->create([
            'key_id' => $this->generateKeyId($environment),
            'secret_encrypted' => Crypt::encryptString($secret),
            'secret_fingerprint' => hash('sha256', $secret),
            'environment' => $environment,
            'scopes' => array_values($attributes['scopes'] ?? []),
            'status' => CredentialStatus::ACTIVE->value,
            'valid_from' => $attributes['valid_from'] ?? now(),
            'expires_at' => $attributes['expires_at'] ?? null,
            'rotated_from_id' => $attributes['rotated_from_id'] ?? null,
        ]);

        return ['credential' => $credential, 'secret' => $secret];
    }

    /**
     * 轮换凭证：生成新凭证，旧凭证进入 ROTATING 过渡期，需显式撤销。
     *
     * @return array{credential: ProductCredential, secret: string}
     *
     * @throws RandomException
     */
    public function rotate(ProductCredential $credential): array
    {
        return DB::transaction(function () use ($credential): array {
            $credential->loadMissing('product');

            $issued = $this->issue($credential->product, [
                'environment' => $credential->environment,
                'scopes' => $credential->scopes ?? [],
                'rotated_from_id' => $credential->ulid,
            ]);

            $credential->forceFill(['status' => CredentialStatus::ROTATING->value])->save();

            return $issued;
        });
    }

    /**
     * 临时禁用。
     */
    public function disable(ProductCredential $credential): ProductCredential
    {
        return $this->changeStatus($credential, CredentialStatus::DISABLED);
    }

    /**
     * 永久撤销。
     */
    public function revoke(ProductCredential $credential): ProductCredential
    {
        return $this->changeStatus($credential, CredentialStatus::REVOKED);
    }

    private function changeStatus(ProductCredential $credential, CredentialStatus $status): ProductCredential
    {
        $credential->forceFill(['status' => $status->value])->save();

        return $credential;
    }

    private function generateKeyId(string $environment): string
    {
        return sprintf('lsa_%s_%s', $environment, bin2hex(random_bytes(12)));
    }
}
