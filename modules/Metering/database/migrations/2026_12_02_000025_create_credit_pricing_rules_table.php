<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_pricing_rules', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_pricing_rules_ulid_unique');
            $table->char('product_id', 26)->comment('products.ulid');
            $table->string('feature_code', 100)->nullable();
            $table->char('model_id', 26)->comment('ai_models.ulid');
            $table->string('rule_code', 64);
            $table->integer('version');
            $table->string('billing_mode', 32)->default('TOKEN')->comment('TOKEN/IMAGE/VIDEO/CALL/FIXED');
            $table->bigInteger('input_credit_rate')->default(0)->comment('每百万输入 Token 积分');
            $table->bigInteger('output_credit_rate')->default(0)->comment('每百万输出 Token 积分');
            $table->bigInteger('image_credit_rate')->default(0);
            $table->bigInteger('video_credit_rate')->default(0);
            $table->bigInteger('fixed_credits')->default(0);
            $table->bigInteger('minimum_credits')->default(0);
            $table->string('rounding_mode', 20)->default('CEIL')->comment('CEIL/FLOOR/HALF_UP');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['product_id', 'rule_code', 'version'], 'credit_pricing_rules_unique');
            $table->index(['product_id', 'feature_code', 'model_id', 'status'], 'credit_pricing_rules_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_pricing_rules');
    }
};
