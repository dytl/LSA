<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('products_ulid_unique');
            $table->string('product_code', 64)->unique('products_product_code_unique');
            $table->string('product_name', 190);
            $table->text('description')->nullable();
            $table->string('base_url', 500)->default('');
            $table->unsignedTinyInteger('status')->default(1)->comment('1 启用 2 禁用');
            $table->json('config')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->index('status', 'products_status_index');
            $table->index('deleted_at', 'products_deleted_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
