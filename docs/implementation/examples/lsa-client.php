<?php

declare(strict_types=1);

/**
 * LSA 产品 API 最小接入示例（PHP 8.1+）。
 *
 * 只依赖 curl 扩展，演示：
 * 1. HMAC-SHA256 请求签名与发送；
 * 2. 开通租户、预扣、用量上报、结算；
 * 3. Webhook 验签。
 *
 * 使用前替换 BASE_URL / KEY_ID / SECRET。
 */
final class LsaClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $keyId,
        private readonly string $secret,
    ) {
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, string>  $extraHeaders
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, ?array $payload = null, array $extraHeaders = []): array
    {
        $method = strtoupper($method);
        $body = $payload === null ? '' : (string) json_encode($payload, JSON_UNESCAPED_UNICODE);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));

        $canonical = implode("\n", [
            $method,
            $path,
            '',
            $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);

        $headers = array_merge([
            'Authorization: LSA-HMAC',
            'X-LSA-Key-Id: ' . $this->keyId,
            'X-LSA-Timestamp: ' . $timestamp,
            'X-LSA-Nonce: ' . $nonce,
            'X-LSA-Signature: ' . hash_hmac('sha256', $canonical, $this->secret),
            'Content-Type: application/json',
            'Accept: application/json',
        ], $extraHeaders);

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 10,
        ]);

        if ($body !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('LSA 请求失败：' . $error);
        }

        $data = json_decode((string) $response, true);
        if (! is_array($data)) {
            throw new RuntimeException('LSA 响应不是合法 JSON：' . $response);
        }

        if ($status >= 400 || ($data['success'] ?? false) !== true) {
            throw new RuntimeException(sprintf(
                'LSA 业务失败 [%s] %s: %s',
                $data['code'] ?? $status,
                $data['message'] ?? 'unknown',
                $data['request_id'] ?? '',
            ));
        }

        return $data;
    }

    /**
     * 校验 Webhook 签名。
     *
     * @param  array<string, string>  $headers  需包含 x-lsa-timestamp / x-lsa-signature（小写键）
     */
    public function verifyWebhook(array $headers, string $rawBody, string $endpointSecret): bool
    {
        $timestamp = (string) ($headers['x-lsa-timestamp'] ?? '');
        $signature = strtolower((string) ($headers['x-lsa-signature'] ?? ''));

        if ($timestamp === '' || $signature === '' || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac(
            'sha256',
            $timestamp . '.' . hash('sha256', $rawBody),
            $endpointSecret,
        );

        return hash_equals($expected, $signature);
    }
}

// ---------------------------------------------------------------------------
// 调用示例
// ---------------------------------------------------------------------------

$client = new LsaClient(
    'https://lsa.example.com/api/v1',
    getenv('LSA_KEY_ID') ?: 'key_id_here',
    getenv('LSA_SECRET') ?: 'secret_here',
);

// 1. 开通租户（业务幂等：同一 external_tenant_id 返回同一租户）
$tenant = $client->request('POST', '/tenants', [
    'external_tenant_id' => 'tenant_001',
    'tenant_name' => '示例租户',
]);
$tenantId = $tenant['data']['tenant_id'];

// 2. 用户映射
$client->request('POST', '/identity/user-mappings', [
    'tenant_id' => $tenantId,
    'external_user_id' => 'user_001',
    'display_name' => '示例用户',
]);

// 3. 创建预扣
$reservation = $client->request('POST', '/credits/reservations', [
    'tenant_id' => $tenantId,
    'external_user_id' => 'user_001',
    'request_id' => 'req_20261202_001',
    'feature_code' => 'chat_completion',
    'estimated_credits' => 100,
]);
$reservationId = $reservation['data']['reservation_id'];

// 4. 上报用量
$client->request('POST', '/usage/events', [
    'tenant_id' => $tenantId,
    'request_id' => 'req_20261202_001',
    'event_seq' => 1,
    'feature_code' => 'chat_completion',
    'reservation_id' => $reservationId,
    'model_code' => 'gpt-4o-mini',
    'usage_status' => 'SUCCEEDED',
    'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
]);

// 5. 结算
$settlement = $client->request('POST', "/credits/reservations/{$reservationId}/settle", [
    'tenant_id' => $tenantId,
    'request_id' => 'req_20261202_001',
    'final' => true,
]);

echo '结算实际消耗：' . $settlement['data']['actual_credits'] . PHP_EOL;

// Webhook 验签示例（框架控制器中）
// $raw = $request->getContent();
// $ok = $client->verifyWebhook(
//     ['x-lsa-timestamp' => $request->header('X-LSA-Timestamp'), 'x-lsa-signature' => $request->header('X-LSA-Signature')],
//     $raw,
//     $endpointSecret,
// );
