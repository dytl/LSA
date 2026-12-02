<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('settlement_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('settlement_items_ulid_unique');
            $table->char('settlement_id', 26);
            $table->char('usage_event_id', 26);
            $table->char('model_id', 26)->nullable();
            $table->char('model_pricing_version_id', 26)->nullable();
            $table->char('credit_pricing_rule_id', 26);
            $table->integer('pricing_rule_version');
            $table->bigInteger('input_tokens')->default(0);
            $table->bigInteger('output_tokens')->default(0);
            $table->bigInteger('image_count')->default(0);
            $table->decimal('video_seconds', 16, 4)->default(0);
            $table->bigInteger('call_count')->default(0);
            $table->decimal('model_cost_amount', 20, 10)->default(0);
            $table->bigInteger('credit_amount')->default(0);
            $table->char('currency', 3)->default('CNY');
            $table->json('calculation_snapshot')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->unique(['settlement_id', 'usage_event_id'], 'settlement_items_event_unique');
            $table->index('usage_event_id', 'settlement_items_event_index');
            $table->index(['model_id', 'created_at'], 'settlement_items_model_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_items');
    }
};
