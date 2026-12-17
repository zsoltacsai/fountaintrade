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
            $table->bigInteger('tax_total_tax_currency')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropColumn('tax_total_tax_currency');
        });
    }
};
