<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchasing_receipt_lines', function (Blueprint $table): void {
            $table->index(['tenant_id', 'product_id', 'id'], 'purchasing_receipt_lines_product_idx');
        });
    }

    public function down(): void
    {
        Schema::table('purchasing_receipt_lines', function (Blueprint $table): void {
            $table->dropIndex('purchasing_receipt_lines_product_idx');
        });
    }
};
