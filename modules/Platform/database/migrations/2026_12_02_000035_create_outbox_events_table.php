<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('outbox_events_ulid_unique');
            $table->string('event_type', 100);
            $table->string('aggregate_type', 64);
            $table->char('aggregate_id', 26);
            $table->json('payload');
            $table->string('status', 20)->default('PENDING')->comment('PENDING/SENT/FAILED');
            $table->integer('retry_count')->default(0);
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index(['status', 'next_retry_at'], 'outbox_events_status_retry_index');
            $table->index(['aggregate_type', 'aggregate_id'], 'outbox_events_aggregate_index');
            $table->index('event_type', 'outbox_events_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
