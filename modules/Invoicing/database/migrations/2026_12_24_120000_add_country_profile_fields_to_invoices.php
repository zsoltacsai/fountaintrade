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
            $table->string('buyer_email', 255)->nullable();
            $table->string('buyer_eu_vat_number', 32)->nullable();
            $table->string('buyer_taxpayer_status', 32)->nullable();
            $table->string('appearance', 16)->nullable();
            $table->boolean('cash_accounting')->default(false);
            $table->decimal('exchange_rate', 14, 6)->nullable();
            $table->string('exchange_rate_source', 64)->nullable();
            $table->date('exchange_rate_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropColumn([
                'buyer_email',
                'buyer_eu_vat_number',
                'buyer_taxpayer_status',
                'appearance',
                'cash_accounting',
                'exchange_rate',
                'exchange_rate_source',
                'exchange_rate_date',
            ]);
        });
    }
};
