<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Products\Enums\CredentialStatus;
use Modules\Products\Models\Product;
use Modules\Products\Models\ProductCredential;
use Modules\Products\Services\ProductCredentialService;
use Modules\Products\Support\RequestSignature;
use Tests\TestCase;
use Throwable;

class ProductHmacAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PROBE_PATH = '/api/v1/_auth_probe';

    private Product $product;

    private ProductCredential $credential;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection()->ping();
        } catch (Throwable $e) {
            $this->markTestSkipped('本地 Redis 未运行，跳过 HMAC 验签测试：' . $e->getMessage());
        }

        Route::middleware('lsa.hmac')->get(self::PROBE_PATH, function (Request $request) {
            return response()->json([
                'product' => $request->attributes->get('lsa_product')->ulid,
                'key_id' => $request->attributes->get('lsa_credential')->key_id,
            ]);
        });

        $this->product = Product::query()->create([
            'product_code' => 'probe_product',
            'product_name' => '探针产品',
            'status' => 1,
        ]);

        $issued = app(ProductCredentialService::class)->issue($this->product);
        $this->credential = $issued['credential'];
        $this->secret = $issued['secret'];
    }

    public function test_valid_signature_passes_and_resolves_product(): void
    {
        $this->withHeaders($this->headers('GET', self::PROBE_PATH))
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('product', $this->product->ulid)
            ->assertJsonPath('key_id', $this->credential->key_id);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $this->withHeaders($this->headers('GET', self::PROBE_PATH, signature: str_repeat('0', 64)))
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_expired_timestamp_is_rejected(): void
    {
        $timestamp = (string) (time() - 301);

        $this->withHeaders($this->headers('GET', self::PROBE_PATH, timestamp: $timestamp))
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_replayed_nonce_is_rejected(): void
    {
        $headers = $this->headers('GET', self::PROBE_PATH);

        $this->withHeaders($headers)->get(self::PROBE_PATH, ['Accept' => 'application/json'])->assertOk();

        $this->withHeaders($headers)
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_disabled_credential_is_rejected(): void
    {
        $this->credential->forceFill(['status' => CredentialStatus::DISABLED->value])->save();

        $this->withHeaders($this->headers('GET', self::PROBE_PATH))
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'CREDENTIAL_REVOKED');
    }

    public function test_expired_credential_is_rejected(): void
    {
        $this->credential->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->withHeaders($this->headers('GET', self::PROBE_PATH))
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'CREDENTIAL_EXPIRED');
    }

    public function test_other_product_secret_cannot_impersonate_identity(): void
    {
        $other = Product::query()->create([
            'product_code' => 'other_product',
            'product_name' => '其他产品',
            'status' => 1,
        ]);

        $otherIssued = app(ProductCredentialService::class)->issue($other);

        // 用 A 的 key_id 搭配 B 的 Secret 计算签名，必须被拒绝。
        $headers = $this->headers('GET', self::PROBE_PATH);
        $headers['X-LSA-Signature'] = $this->signWithSecret($otherIssued['secret'], $headers);

        $this->withHeaders($headers)
            ->get(self::PROBE_PATH, ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    /**
     * @return array<string, string>
     */
    private function headers(
        string $method,
        string $uri,
        string $body = '',
        ?string $timestamp = null,
        ?string $nonce = null,
        ?string $signature = null,
    ): array {
        $timestamp ??= (string) time();
        $nonce ??= (string) Str::ulid();

        $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
        $query = parse_url($uri, PHP_URL_QUERY) ?: null;

        $canonical = RequestSignature::canonical($method, $path, $query, $timestamp, $nonce, $body);

        return [
            'Authorization' => 'LSA-HMAC',
            'X-LSA-Key-Id' => $this->credential->key_id,
            'X-LSA-Timestamp' => $timestamp,
            'X-LSA-Nonce' => $nonce,
            'X-LSA-Signature' => $signature ?? RequestSignature::sign($this->secret, $canonical),
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function signWithSecret(string $secret, array $headers): string
    {
        $canonical = RequestSignature::canonical(
            'GET',
            self::PROBE_PATH,
            null,
            $headers['X-LSA-Timestamp'],
            $headers['X-LSA-Nonce'],
            '',
        );

        return RequestSignature::sign($secret, $canonical);
    }
}
