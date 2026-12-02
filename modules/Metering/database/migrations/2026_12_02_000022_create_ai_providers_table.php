<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('ai_providers_ulid_unique');
            $table->string('provider_code', 64)->unique('ai_providers_code_unique');
            $table->string('provider_name', 100);
            $table->unsignedTinyInteger('status')->default(1);
            $table->json('config')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
    }
};
