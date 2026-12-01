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
            $table->string('invoice_number', 64)->nullable();
            $table->string('invoice_type', 16)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->unsignedBigInteger('original_invoice_id')->nullable();
            $table->string('provider_code', 64)->nullable();
            $table->string('provider_invoice_id', 128)->nullable();
            $table->string('operation_key', 128)->nullable();
            $table->string('pdf_path', 512)->nullable();
            $table->json('seller_snapshot')->nullable();
            $table->unique(['tenant_id', 'invoice_number']);
            $table->unique(['tenant_id', 'operation_key']);
            $table->index(['tenant_id', 'original_invoice_id']);
            $table->foreign(['tenant_id', 'original_invoice_id'])
                ->references(['tenant_id', 'id'])
                ->on('invoicing_invoices');
        });

        Schema::create('invoicing_number_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedSmallInteger('series_year');
            $table->string('prefix', 32);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'series_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_number_series');

        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'original_invoice_id']);
            $table->dropUnique(['tenant_id', 'invoice_number']);
            $table->dropUnique(['tenant_id', 'operation_key']);
            $table->dropIndex(['tenant_id', 'original_invoice_id']);
            $table->dropColumn([
                'invoice_number',
                'invoice_type',
                'issued_at',
                'original_invoice_id',
                'provider_code',
                'provider_invoice_id',
                'operation_key',
                'pdf_path',
                'seller_snapshot',
            ]);
        });
    }
};
