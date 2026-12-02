<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('credit_reservation_allocations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ulid', 26)->unique('credit_reservation_allocations_ulid_unique');
            $table->char('reservation_id', 26);
            $table->char('wallet_id', 26);
            $table->char('credit_lot_id', 26);
            $table->bigInteger('reserved_credits')->default(0);
            $table->bigInteger('consumed_credits')->default(0);
            $table->bigInteger('released_credits')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();

            $table->unique(['reservation_id', 'credit_lot_id'], 'credit_reservation_allocations_unique');
            $table->index(['wallet_id', 'credit_lot_id'], 'credit_reservation_allocations_wallet_lot_index');
            $table->index('reservation_id', 'credit_reservation_allocations_reservation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_reservation_allocations');
    }
};
