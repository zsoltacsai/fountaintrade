<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 26)->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('provider_invoice_id', 128);
            $table->boolean('livemode');
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->char('currency', 3);
            $table->bigInteger('net_minor');
            $table->bigInteger('tax_minor');
            $table->bigInteger('gross_minor');
            $table->string('tax_treatment', 24);
            $table->unsignedInteger('tax_rate_basis_points');
            $table->string('customer_country', 2);
            $table->string('customer_vat_id', 32)->nullable();
            $table->string('vies_ref', 64)->nullable();
            $table->string('status', 16);
            $table->timestamp('paid_at')->nullable();
            $table->string('invoicing_invoice_id', 64)->nullable();
            $table->string('invoice_request_key', 191)->unique();
            $table->boolean('amount_mismatch')->default(false);
            $table->string('review_reason', 40)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'livemode', 'provider_invoice_id']);
            $table->index(['tenant_id', 'paid_at']);
            $table->index(['status', 'livemode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_invoices');
    }
};
