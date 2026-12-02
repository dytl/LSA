<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prices', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('plan_prices_ulid_unique');
            $table->char('plan_id', 26)->comment('plans.ulid');
            $table->string('price_code', 64)->unique('plan_prices_price_code_unique');
            $table->string('billing_cycle', 20)->default('month');
            $table->bigInteger('amount_minor')->default(0)->comment('最小货币单位');
            $table->char('currency', 3)->default('CNY');
            $table->integer('trial_days')->default(0);
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->index(['plan_id', 'status'], 'plan_prices_plan_status_index');
            $table->index(['plan_id', 'billing_cycle'], 'plan_prices_plan_cycle_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_prices');
    }
};
