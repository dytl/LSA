<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_packages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_packages_ulid_unique');
            $table->char('product_id', 26);
            $table->string('package_code', 64);
            $table->string('package_name', 190);
            $table->bigInteger('credits');
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('CNY');
            $table->integer('validity_days')->nullable()->comment('NULL 表示长期有效');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_until')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['product_id', 'package_code'], 'credit_packages_code_unique');
            $table->index(['product_id', 'status', 'effective_from'], 'credit_packages_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_packages');
    }
};
