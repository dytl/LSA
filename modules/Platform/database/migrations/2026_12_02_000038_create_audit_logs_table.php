<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('audit_logs_ulid_unique');
            $table->string('actor_type', 32)->nullable();
            $table->string('actor_id', 64)->nullable();
            $table->char('tenant_id', 26)->nullable();
            $table->char('product_id', 26)->nullable();
            $table->string('action', 100);
            $table->string('resource_type', 64)->nullable();
            $table->string('resource_id', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->json('changes')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index(['tenant_id', 'created_at'], 'audit_logs_tenant_index');
            $table->index(['actor_type', 'actor_id', 'created_at'], 'audit_logs_actor_index');
            $table->index(['resource_type', 'resource_id'], 'audit_logs_resource_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
