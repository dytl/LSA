<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Illuminate\Support\Facades\Crypt;

/**
 * Webhook 密钥与签名。
 */
class WebhookSigner
{
    public function generateSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function encrypt(string $secret): string
    {
        return Crypt::encryptString($secret);
    }

    public function decrypt(string $encrypted): string
    {
        return Crypt::decryptString($encrypted);
    }

    public function sign(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . hash('sha256', $body), $secret);
    }
}
