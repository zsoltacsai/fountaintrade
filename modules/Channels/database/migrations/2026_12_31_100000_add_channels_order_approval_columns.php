<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->string('operation_key', 64)->nullable();
            $table->unsignedBigInteger('fulfilment_location_id')->nullable();

            $table->unique(['tenant_id', 'operation_key'], 'channels_orders_operation_key_unique');
        });

        Schema::table('channels_order_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('stock_movement_id')->nullable();
        });
    }

    public function down(): void {}
};
