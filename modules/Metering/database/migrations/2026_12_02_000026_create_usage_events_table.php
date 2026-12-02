<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('usage_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('usage_events_ulid_unique');
            $table->string('event_no', 64)->unique('usage_events_no_unique');
            $table->string('external_event_id', 120)->nullable();
            $table->char('reservation_id', 26);
            $table->integer('event_seq');
            $table->char('tenant_id', 26);
            $table->char('product_id', 26);
            $table->char('user_id', 26)->nullable();
            $table->string('feature_code', 100)->nullable();
            $table->string('provider_code_snapshot', 64)->nullable();
            $table->char('model_id', 26)->nullable();
            $table->string('model_code_snapshot', 100);
            $table->string('billing_unit', 32)->default('TOKEN');
            $table->bigInteger('input_tokens')->default(0);
            $table->bigInteger('output_tokens')->default(0);
            $table->bigInteger('image_count')->default(0);
            $table->decimal('video_seconds', 16, 4)->default(0);
            $table->decimal('audio_seconds', 16, 4)->default(0);
            $table->bigInteger('call_count')->default(0);
            $table->string('usage_status', 20)->default('SUCCEEDED');
            $table->unsignedTinyInteger('billable')->default(1);
            $table->json('raw_usage')->nullable();
            $table->char('payload_hash', 64);
            $table->dateTime('occurred_at');
            $table->dateTime('reported_at');
            $table->string('status', 20)->default('RECEIVED')->comment('RECEIVED/VALIDATED/SETTLED/REJECTED');
            $table->dateTime('created_at')->nullable();

            $table->unique(['reservation_id', 'event_seq'], 'usage_events_reservation_seq_unique');
            $table->unique(['product_id', 'tenant_id', 'external_event_id'], 'usage_events_external_unique');
            $table->index(['tenant_id', 'product_id', 'occurred_at'], 'usage_events_tenant_product_index');
            $table->index(['model_id', 'occurred_at'], 'usage_events_model_index');
            $table->index(['reservation_id', 'status'], 'usage_events_reservation_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_events');
    }
};
