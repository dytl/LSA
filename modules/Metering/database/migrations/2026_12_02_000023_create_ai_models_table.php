<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('ai_models', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('ai_models_ulid_unique');
            $table->char('provider_id', 26)->comment('ai_providers.ulid');
            $table->string('model_code', 100);
            $table->string('model_name', 190);
            $table->string('model_type', 32)->default('TEXT')->comment('TEXT/IMAGE/VIDEO/AUDIO');
            $table->string('billing_unit', 32)->default('TOKEN')->comment('TOKEN/IMAGE/SECOND/CALL');
            $table->unsignedTinyInteger('status')->default(1);
            $table->json('metadata')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['provider_id', 'model_code'], 'ai_models_provider_model_unique');
            $table->index('model_code', 'ai_models_model_code_index');
            $table->index(['model_type', 'status'], 'ai_models_type_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};
