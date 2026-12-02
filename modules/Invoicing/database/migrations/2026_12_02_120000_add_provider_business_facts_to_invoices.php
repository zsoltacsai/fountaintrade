<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->string('buyer_street', 255)->nullable();
            $table->string('buyer_house_number', 32)->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('fulfillment_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('payment_method', 32)->nullable();
            $table->char('language_code', 2)->nullable();
            $table->timestamp('issue_attempted_at')->nullable();
        });

        Schema::table('invoicing_invoice_lines', function (Blueprint $table): void {
            $table->string('unit', 32)->nullable();
            $table->string('vat_rate_code', 32)->nullable();
        });

        DB::table('invoicing_invoices')
            ->where('status', 'uncertain')
            ->whereNotNull('issued_at')
            ->update([
                'issue_attempted_at' => DB::raw('issued_at'),
                'issued_at' => null,
            ]);
    }

    public function down(): void
    {
        DB::table('invoicing_invoices')
            ->where('status', 'uncertain')
            ->whereNull('issued_at')
            ->whereNotNull('issue_attempted_at')
            ->update(['issued_at' => DB::raw('issue_attempted_at')]);

        Schema::table('invoicing_invoice_lines', function (Blueprint $table): void {
            $table->dropColumn(['unit', 'vat_rate_code']);
        });

        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropColumn(['buyer_street', 'buyer_house_number', 'invoice_date', 'fulfillment_date', 'due_date', 'payment_method', 'language_code', 'issue_attempted_at']);
        });
    }
};
