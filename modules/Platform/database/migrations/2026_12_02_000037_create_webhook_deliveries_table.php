<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('webhook_deliveries_ulid_unique');
            $table->char('endpoint_id', 26);
            $table->char('event_id', 26);
            $table->string('delivery_no', 64)->unique('webhook_deliveries_no_unique');
            $table->json('payload');
            $table->integer('response_code')->nullable();
            $table->text('response_body')->nullable();
            $table->string('status', 20)->default('PENDING')->comment('PENDING/SUCCEEDED/FAILED');
            $table->integer('retry_count')->default(0);
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->unique(['endpoint_id', 'event_id'], 'webhook_deliveries_endpoint_event_unique');
            $table->index(['status', 'next_retry_at'], 'webhook_deliveries_status_retry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
