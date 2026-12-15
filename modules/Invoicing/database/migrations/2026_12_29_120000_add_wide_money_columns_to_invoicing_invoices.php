<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->bigInteger('net_minor')->nullable();
            $table->bigInteger('vat_minor')->nullable();
            $table->bigInteger('gross_minor')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->integer('net_total')->nullable()->change();
            $table->integer('vat_total')->nullable()->change();
            $table->integer('gross_total')->nullable()->change();
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('invoicing_invoice_lines', static function (Blueprint $table): void {
            $table->bigInteger('unit_price_net_minor')->nullable();
            $table->bigInteger('net_minor')->nullable();
            $table->bigInteger('vat_minor')->nullable();
            $table->bigInteger('gross_minor')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('invoicing_invoice_lines', static function (Blueprint $table): void {
            $table->integer('unit_price_net')->nullable()->change();
            $table->integer('net_total')->nullable()->change();
            $table->integer('vat_total')->nullable()->change();
            $table->integer('gross_total')->nullable()->change();
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('invoicing_invoice_lines', static function (Blueprint $table): void {
            $table->dropColumn(['unit_price_net_minor', 'net_minor', 'vat_minor', 'gross_minor']);
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->dropColumn(['net_minor', 'vat_minor', 'gross_minor']);
        }, OnlineAlgorithm::Instant);
    }
};
