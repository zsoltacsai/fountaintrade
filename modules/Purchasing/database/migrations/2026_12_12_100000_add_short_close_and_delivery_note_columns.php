<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchasing_orders', function (Blueprint $table): void {
            $table->timestamp('closed_at')->nullable()->after('cancelled_at');
            $table->unsignedBigInteger('closed_by')->nullable()->after('closed_at');
            $table->string('close_reason', 500)->nullable()->after('closed_by');
        });

        Schema::table('purchasing_receipts', function (Blueprint $table): void {
            $table->string('delivery_note_override_reason', 500)->nullable()->after('delivery_note_number');

            $table->index(['tenant_id', 'supplier_id', 'delivery_note_number'], 'purchasing_receipts_supplier_delivery_note_idx');
        });
    }

    public function down(): void
    {
        Schema::table('purchasing_receipts', function (Blueprint $table): void {
            $table->dropIndex('purchasing_receipts_supplier_delivery_note_idx');
            $table->dropColumn('delivery_note_override_reason');
        });

        Schema::table('purchasing_orders', function (Blueprint $table): void {
            $table->dropColumn(['closed_at', 'closed_by', 'close_reason']);
        });
    }
};
