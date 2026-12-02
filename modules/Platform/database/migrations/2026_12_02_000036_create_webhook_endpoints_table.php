<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('webhook_endpoints_ulid_unique');
            $table->char('product_id', 26);
            $table->string('endpoint_url', 500);
            $table->text('signing_secret_encrypted');
            $table->json('event_types');
            $table->unsignedTinyInteger('status')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->index(['product_id', 'status'], 'webhook_endpoints_product_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_endpoints');
    }
};
