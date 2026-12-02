<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('plans_ulid_unique');
            $table->string('plan_code', 64)->unique('plans_plan_code_unique');
            $table->string('plan_name', 100);
            $table->text('description')->nullable();
            $table->string('plan_type', 32)->nullable();
            $table->string('billing_cycle', 20)->default('month')->comment('month/year/lifetime');
            $table->unsignedTinyInteger('status')->default(1)->comment('1 启用 2 禁用');
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->index(['status', 'sort_order'], 'plans_status_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
