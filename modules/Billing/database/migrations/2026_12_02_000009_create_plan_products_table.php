<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('plan_products', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('plan_products_ulid_unique');
            $table->char('plan_id', 26)->comment('plans.ulid');
            $table->char('product_id', 26)->comment('products.ulid');
            $table->dateTime('created_at')->nullable();
            $table->unique(['plan_id', 'product_id'], 'plan_products_plan_product_unique');
            $table->index(['product_id', 'plan_id'], 'plan_products_product_plan_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_products');
    }
};
