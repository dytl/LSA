<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('plan_credit_grants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('plan_credit_grants_ulid_unique');
            $table->char('plan_id', 26)->comment('plans.ulid');
            $table->char('product_id', 26)->comment('products.ulid');
            $table->string('rule_code', 64);
            $table->integer('version')->default(1);
            $table->bigInteger('credits')->default(0);
            $table->string('grant_timing', 20)->default('ON_SUBSCRIBE')->comment('ON_SUBSCRIBE/RENEWAL/ONE_TIME');
            $table->integer('validity_days')->nullable()->comment('NULL 表示长期有效');
            $table->string('grant_cycle', 20)->default('ONCE')->comment('ONCE/MONTH/YEAR');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->unique(['plan_id', 'product_id', 'rule_code', 'version'], 'plan_credit_grants_rule_version_unique');
            $table->index(['plan_id', 'product_id', 'status', 'effective_from'], 'plan_credit_grants_plan_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_credit_grants');
    }
};
