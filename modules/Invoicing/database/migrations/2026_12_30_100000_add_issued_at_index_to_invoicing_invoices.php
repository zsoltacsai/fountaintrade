<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->index(['tenant_id', 'status', 'issued_at'], 'invoicing_invoices_report_index');
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropIndex('invoicing_invoices_report_index');
        });
    }
};
