<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('status', 16);
            $table->string('buyer_name');
            $table->string('buyer_tax_number', 32)->nullable();
            $table->string('buyer_country_code', 2);
            $table->string('buyer_postal_code', 16)->nullable();
            $table->string('buyer_city', 120)->nullable();
            $table->string('buyer_address_line')->nullable();
            $table->char('currency_code', 3);
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'created_at', 'id']);
        });

        Schema::create('invoicing_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->integer('unit_price_net');
            $table->integer('vat_rate_basis_points');
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->timestamps();

            $table->index(['tenant_id', 'invoice_id', 'id']);
            $table->foreign(['tenant_id', 'invoice_id'])
                ->references(['tenant_id', 'id'])
                ->on('invoicing_invoices')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_invoice_lines');
        Schema::dropIfExists('invoicing_invoices');
    }
};
