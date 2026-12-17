<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicinghu_nav_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('environment', 16);
            $table->string('operation', 32);
            $table->string('request_id', 30)->unique();
            $table->string('transaction_id', 30)->nullable();
            $table->string('status', 16);
            $table->char('payload_sha256', 64);
            $table->string('payload_path', 255);
            $table->timestamp('sent_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error_code', 64)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'transaction_id'], 'invoicinghu_nav_tx_transaction');
            $table->index(['tenant_id', 'status'], 'invoicinghu_nav_tx_status');
        });

        Schema::create('invoicinghu_nav_transaction_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('nav_transaction_id')->constrained('invoicinghu_nav_transactions')->restrictOnDelete();
            $table->unsignedSmallInteger('index');
            $table->string('invoice_number', 50);
            $table->string('invoice_operation', 16);
            $table->string('invoice_status', 16)->nullable();
            $table->string('result', 24)->nullable();
            $table->json('messages')->nullable();
            $table->timestamps();

            $table->unique(['nav_transaction_id', 'index'], 'invoicinghu_nav_item_unique');
            $table->index(['tenant_id', 'invoice_number'], 'invoicinghu_nav_item_number');
        });
    }

    public function down(): void {}
};
