<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_reservation_topups', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_reservation_topups_ulid_unique');
            $table->char('reservation_id', 26);
            $table->char('wallet_id', 26);
            $table->string('topup_no', 64)->unique('credit_reservation_topups_no_unique');
            $table->string('idempotency_key', 120);
            $table->bigInteger('requested_credits')->default(0);
            $table->bigInteger('granted_credits')->default(0);
            $table->string('status', 24)->comment('SUCCEEDED/INSUFFICIENT/REJECTED/LIMIT_EXCEEDED');
            $table->integer('attempt_no');
            $table->string('rejection_code', 64)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('completed_at')->nullable();

            $table->unique(['reservation_id', 'idempotency_key'], 'credit_reservation_topups_idempotency_unique');
            $table->unique(['reservation_id', 'attempt_no'], 'credit_reservation_topups_attempt_unique');
            $table->index(['wallet_id', 'status', 'created_at'], 'credit_reservation_topups_wallet_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_reservation_topups');
    }
};
