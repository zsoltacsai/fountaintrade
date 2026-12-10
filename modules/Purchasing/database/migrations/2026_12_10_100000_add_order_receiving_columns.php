<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchasing_order_lines', function (Blueprint $table): void {
            $table->decimal('received_quantity', 12, 3)->default(0)->after('quantity');
        });

        Schema::table('purchasing_receipts', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable()->after('supplier_name');
            $table->string('delivery_note_number', 64)->nullable()->after('note');
            $table->string('idempotency_key', 64)->nullable()->after('delivery_note_number');
            $table->char('idempotency_hash', 64)->nullable()->after('idempotency_key');

            $table->index(['tenant_id', 'order_id']);
            $table->unique(['tenant_id', 'idempotency_key']);
        });

        Schema::table('purchasing_receipt_lines', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_line_id')->nullable()->after('receipt_id');

            $table->index(['tenant_id', 'order_line_id']);
        });
    }

    public function down(): void
    {
        Schema::table('purchasing_receipt_lines', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'order_line_id']);
            $table->dropColumn('order_line_id');
        });

        Schema::table('purchasing_receipts', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'idempotency_key']);
            $table->dropIndex(['tenant_id', 'order_id']);
            $table->dropColumn(['order_id', 'delivery_note_number', 'idempotency_key', 'idempotency_hash']);
        });

        Schema::table('purchasing_order_lines', function (Blueprint $table): void {
            $table->dropColumn('received_quantity');
        });
    }
};
