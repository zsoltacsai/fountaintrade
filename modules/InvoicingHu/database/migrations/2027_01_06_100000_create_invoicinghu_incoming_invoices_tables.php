<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicinghu_incoming_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('environment', 16);
            $table->string('invoice_number', 50);
            $table->string('supplier_tax_number', 16);
            $table->string('supplier_name', 512)->nullable();
            $table->string('customer_tax_number', 16)->nullable();
            $table->string('customer_name', 512)->nullable();
            $table->date('issue_date');
            $table->date('delivery_date')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('payment_method', 32)->nullable();
            $table->char('currency_code', 3);
            $table->string('invoice_category', 16);
            $table->string('nav_operation', 16);
            $table->string('original_invoice_number', 50)->nullable();
            $table->unsignedInteger('modification_index')->nullable();
            $table->bigInteger('net_huf_minor')->nullable();
            $table->bigInteger('vat_huf_minor')->nullable();
            $table->bigInteger('net_minor')->nullable();
            $table->bigInteger('vat_minor')->nullable();
            $table->bigInteger('gross_minor')->nullable();
            $table->string('nav_transaction_id', 30)->nullable();
            $table->timestamp('nav_inserted_at')->nullable();
            $table->string('raw_path', 255)->nullable();
            $table->char('raw_sha256', 64)->nullable();
            $table->string('unreadable_reason', 32)->nullable();
            $table->timestamp('fetched_at');
            $table->timestamp('details_fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'environment', 'invoice_number', 'supplier_tax_number'], 'invoicinghu_incoming_unique');
            $table->unique(['id', 'tenant_id'], 'invoicinghu_incoming_id_tenant');
            $table->index(['tenant_id', 'issue_date'], 'invoicinghu_incoming_issue_date');
            $table->index(['tenant_id', 'supplier_tax_number'], 'invoicinghu_incoming_supplier');
            $table->index(['tenant_id', 'details_fetched_at'], 'invoicinghu_incoming_pending_details');
        });

        Schema::create('invoicinghu_incoming_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('incoming_invoice_id');
            $table->unsignedInteger('line_number');
            $table->string('description', 512);
            $table->decimal('quantity', 20, 6)->nullable();
            $table->string('unit', 32)->nullable();
            $table->unsignedInteger('vat_rate_bp')->nullable();
            $table->string('vat_label', 24)->nullable();
            $table->bigInteger('net_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('gross_minor');
            $table->timestamps();

            $table->unique(['incoming_invoice_id', 'line_number'], 'invoicinghu_incoming_line_unique');
            $table->foreign('tenant_id', 'invoicinghu_incoming_line_tenant')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['incoming_invoice_id', 'tenant_id'], 'invoicinghu_incoming_line_invoice')->references(['id', 'tenant_id'])->on('invoicinghu_incoming_invoices')->restrictOnDelete();
        });

        Schema::create('invoicinghu_incoming_vat_summary', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('incoming_invoice_id');
            $table->unsignedSmallInteger('position');
            $table->unsignedInteger('vat_rate_bp')->nullable();
            $table->string('vat_label', 24)->nullable();
            $table->bigInteger('net_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('gross_minor');
            $table->timestamps();

            $table->unique(['incoming_invoice_id', 'position'], 'invoicinghu_incoming_vat_unique');
            $table->foreign('tenant_id', 'invoicinghu_incoming_vat_tenant')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['incoming_invoice_id', 'tenant_id'], 'invoicinghu_incoming_vat_invoice')->references(['id', 'tenant_id'])->on('invoicinghu_incoming_invoices')->restrictOnDelete();
        });

        Schema::create('invoicinghu_incoming_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->char('run_id', 26);
            $table->string('environment', 16);
            $table->string('initiated_by', 16);
            $table->date('window_from');
            $table->date('window_to');
            $table->string('status', 16);
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('digests')->default(0);
            $table->unsignedInteger('stored')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('failed_invoices')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->date('next_start')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'environment', 'status'], 'invoicinghu_incoming_runs_status');
            $table->index(['tenant_id', 'run_id'], 'invoicinghu_incoming_runs_run');
            $table->index(['tenant_id', 'started_at'], 'invoicinghu_incoming_runs_started');
        });
    }

    public function down(): void {}
};
