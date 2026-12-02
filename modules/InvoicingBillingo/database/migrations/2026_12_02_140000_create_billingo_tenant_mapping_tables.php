<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_billingo_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('invoice_block_id', 64)->nullable();
            $table->string('seller_bank_account_id', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('invoicing_billingo_partner_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('buyer_fingerprint', 64);
            $table->string('partner_id', 64);
            $table->timestamps();
            $table->unique(['tenant_id', 'buyer_fingerprint'], 'billingo_partner_tenant_fp_unique');
            $table->index(['tenant_id', 'partner_id'], 'billingo_partner_tenant_id_idx');
        });

        Schema::create('invoicing_billingo_vat_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('vat_rate_code', 64);
            $table->unsignedSmallInteger('rate_basis_points');
            $table->string('billingo_vat_code', 64);
            $table->timestamps();
            $table->unique(['tenant_id', 'vat_rate_code'], 'billingo_vat_tenant_rate_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_billingo_vat_mappings');
        Schema::dropIfExists('invoicing_billingo_partner_mappings');
        Schema::dropIfExists('invoicing_billingo_settings');
    }
};
