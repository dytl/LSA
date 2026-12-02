<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('tenants_ulid_unique');
            $table->string('tenant_code', 64)->unique('tenants_tenant_code_unique');
            $table->string('tenant_name', 190);
            $table->string('tenant_type', 32)->nullable();
            $table->string('contact_name', 100)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1 启用 2 禁用');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->index('status', 'tenants_status_index');
            $table->index('deleted_at', 'tenants_deleted_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
