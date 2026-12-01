<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('tax_number', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('address_line')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'name']);
        });

        Schema::create('purchasing_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('supplier_name')->nullable();
            $table->unsignedBigInteger('location_id');
            $table->char('currency_code', 3);
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'received_at', 'id']);

            $table->foreign('supplier_id')
                ->references('id')
                ->on('purchasing_suppliers')
                ->nullOnDelete();
        });

        Schema::create('purchasing_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedBigInteger('product_id');
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->integer('unit_cost_net');
            $table->integer('vat_rate_basis_points');
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->timestamps();

            $table->index(['tenant_id', 'receipt_id', 'id']);
            $table->foreign(['tenant_id', 'receipt_id'])
                ->references(['tenant_id', 'id'])
                ->on('purchasing_receipts')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchasing_receipt_lines');
        Schema::dropIfExists('purchasing_receipts');
        Schema::dropIfExists('purchasing_suppliers');
    }
};
