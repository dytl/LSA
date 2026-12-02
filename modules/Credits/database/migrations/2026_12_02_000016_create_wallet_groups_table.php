<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_groups', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('wallet_groups_ulid_unique');
            $table->char('tenant_id', 26)->comment('tenants.ulid');
            $table->string('group_code', 64);
            $table->string('scope_type', 20)->default('PRODUCT');
            $table->char('scope_product_id', 26);
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->unique(['tenant_id', 'group_code'], 'wallet_groups_tenant_code_unique');
            $table->unique(['tenant_id', 'scope_type', 'scope_product_id'], 'wallet_groups_tenant_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_groups');
    }
};
