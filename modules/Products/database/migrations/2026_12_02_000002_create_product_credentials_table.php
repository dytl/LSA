<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('product_credentials', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('product_credentials_ulid_unique');
            // 关联 products.ulid，对外不暴露自增主键
            $table->char('product_id', 26);
            $table->string('key_id', 64)->unique('product_credentials_key_id_unique');
            $table->text('secret_encrypted');
            $table->char('secret_fingerprint', 64);
            $table->string('environment', 20)->default('live')->comment('test/live');
            $table->json('scopes')->nullable();
            $table->string('status', 20)->default('ACTIVE')->comment('ACTIVE/ROTATING/DISABLED/REVOKED/EXPIRED');
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->char('rotated_from_id', 26)->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['product_id', 'environment', 'status'], 'product_credentials_product_env_status_index');
            $table->index(['expires_at', 'status'], 'product_credentials_expiry_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_credentials');
    }
};
