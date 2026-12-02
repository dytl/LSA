<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('product_tenants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('product_tenants_ulid_unique');
            $table->char('tenant_id', 26)->comment('tenants.ulid');
            $table->char('product_id', 26)->comment('products.ulid');
            $table->string('external_tenant_id', 100);
            $table->string('external_tenant_code', 100)->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1 启用 2 禁用');
            $table->dateTime('created_at')->nullable();
            $table->unique(['tenant_id', 'product_id'], 'product_tenants_tenant_product_unique');
            $table->unique(['product_id', 'external_tenant_id'], 'product_tenants_product_external_unique');
            $table->index(['product_id', 'status'], 'product_tenants_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_tenants');
    }
};
