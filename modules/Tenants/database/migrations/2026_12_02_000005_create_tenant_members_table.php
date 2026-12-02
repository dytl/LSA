<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_members', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('tenant_members_ulid_unique');
            $table->char('tenant_id', 26)->comment('tenants.ulid');
            $table->char('user_id', 26)->comment('users.ulid');
            $table->string('role', 32)->default('member')->comment('owner/admin/member');
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('joined_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unique(['tenant_id', 'user_id'], 'tenant_members_tenant_user_unique');
            $table->index(['user_id', 'status'], 'tenant_members_user_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_members');
    }
};
