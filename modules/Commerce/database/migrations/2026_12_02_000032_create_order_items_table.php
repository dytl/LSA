<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('order_items_ulid_unique');
            $table->char('order_id', 26);
            $table->string('item_type', 32)->comment('PLAN/CREDIT_PACKAGE');
            $table->char('item_id', 26)->comment('plan.ulid 或 credit_package.ulid');
            $table->string('item_code', 64);
            $table->string('item_name', 190);
            $table->integer('quantity')->default(1);
            $table->bigInteger('unit_price_minor');
            $table->bigInteger('amount_minor');
            $table->json('snapshot')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index('order_id', 'order_items_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
