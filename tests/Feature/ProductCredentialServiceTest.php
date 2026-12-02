<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Products\Enums\CredentialStatus;
use Modules\Products\Models\Product;
use Modules\Products\Services\ProductCredentialService;
use Tests\TestCase;

class ProductCredentialServiceTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private ProductCredentialService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::query()->create([
            'product_code' => 'credential_product',
            'product_name' => '凭证产品',
            'status' => 1,
        ]);

        $this->service = app(ProductCredentialService::class);
    }

    public function test_issue_stores_encrypted_secret_and_fingerprint(): void
    {
        $issued = $this->service->issue($this->product);
        $credential = $issued['credential']->fresh();

        $this->assertSame(64, strlen($issued['secret']));
        $this->assertNotSame($issued['secret'], $credential->secret_encrypted);
        $this->assertSame(hash('sha256', $issued['secret']), $credential->secret_fingerprint);
        $this->assertSame(CredentialStatus::ACTIVE->value, $credential->status);
        $this->assertArrayNotHasKey('secret_encrypted', $credential->toArray());
        $this->assertSame($this->product->ulid, $credential->product_id);
    }

    public function test_rotate_keeps_old_credential_in_rotating_state(): void
    {
        $issued = $this->service->issue($this->product);

        $rotated = $this->service->rotate($issued['credential']);

        $this->assertNotSame($issued['credential']->key_id, $rotated['credential']->key_id);
        $this->assertSame($issued['credential']->ulid, $rotated['credential']->rotated_from_id);
        $this->assertSame(
            CredentialStatus::ROTATING->value,
            $issued['credential']->fresh()->status,
        );
    }

    public function test_disable_and_revoke_change_status(): void
    {
        $issued = $this->service->issue($this->product);

        $disabled = $this->service->disable($issued['credential']);
        $this->assertSame(CredentialStatus::DISABLED->value, $disabled->fresh()->status);

        $revoked = $this->service->revoke($disabled);
        $this->assertSame(CredentialStatus::REVOKED->value, $revoked->fresh()->status);
    }
}
