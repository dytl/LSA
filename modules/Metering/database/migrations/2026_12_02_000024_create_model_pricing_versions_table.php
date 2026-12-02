<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('model_pricing_versions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('model_pricing_versions_ulid_unique');
            $table->char('model_id', 26)->comment('ai_models.ulid');
            $table->integer('version');
            $table->char('currency', 3)->default('CNY');
            $table->decimal('input_price_per_million', 20, 10)->default(0);
            $table->decimal('output_price_per_million', 20, 10)->default(0);
            $table->decimal('image_price', 20, 10)->default(0);
            $table->decimal('video_price_per_second', 20, 10)->default(0);
            $table->decimal('fixed_call_price', 20, 10)->default(0);
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();

            $table->unique(['model_id', 'version'], 'model_pricing_versions_unique');
            $table->index(['model_id', 'status', 'effective_from'], 'model_pricing_versions_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_pricing_versions');
    }
};
