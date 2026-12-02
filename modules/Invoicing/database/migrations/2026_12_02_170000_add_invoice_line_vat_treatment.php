<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_invoice_lines', function (Blueprint $table): void {
            $table->string('vat_treatment', 32)->default('unclassified');
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_invoice_lines', function (Blueprint $table): void {
            $table->dropColumn('vat_treatment');
        });
    }
};
