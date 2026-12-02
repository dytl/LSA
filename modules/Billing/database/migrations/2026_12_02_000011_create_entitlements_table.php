<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('entitlements', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('entitlements_ulid_unique');
            $table->string('entitlement_code', 100)->unique('entitlements_code_unique');
            $table->string('entitlement_name', 100);
            $table->string('entitlement_type', 20)->default('BOOLEAN')->comment('BOOLEAN/QUOTA/METERED');
            $table->string('unit', 32)->nullable();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlements');
    }
};
