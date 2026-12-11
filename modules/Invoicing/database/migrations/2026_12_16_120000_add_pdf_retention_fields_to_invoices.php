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
            $table->string('pdf_sha256', 64)->nullable()->after('pdf_path');
            $table->timestamp('legal_hold_at')->nullable()->after('pdf_sha256');
            $table->timestamp('pdf_deleted_at')->nullable()->after('legal_hold_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropColumn(['pdf_sha256', 'legal_hold_at', 'pdf_deleted_at']);
        });
    }
};
