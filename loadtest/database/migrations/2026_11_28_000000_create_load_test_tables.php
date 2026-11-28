<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lt_tenants', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->string('size', 8);
            $table->unsignedInteger('product_count');
            $table->unsignedInteger('sales_per_day');
            $table->unsignedTinyInteger('registers');
            $table->unsignedBigInteger('first_product_id')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('lt_registers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->unsignedSmallInteger('register_no');
            $table->unsignedBigInteger('last_receipt_no')->default(0);
            $table->unique(['tenant_id', 'register_no']);
        });

        Schema::create('lt_products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->string('sku', 32);
            $table->string('barcode', 14);
            $table->string('name', 120);
            $table->unsignedBigInteger('price');
            $table->unsignedSmallInteger('vat_rate');
            $table->timestamps();
            $table->unique(['tenant_id', 'sku']);
            $table->unique(['tenant_id', 'barcode']);
            $table->index(['tenant_id', 'name']);
        });

        Schema::create('lt_stock', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedSmallInteger('location_id');
            $table->decimal('quantity', 14, 3);
            $table->timestamp('updated_at')->nullable();
            $table->unique(['tenant_id', 'product_id', 'location_id']);
        });

        Schema::create('lt_sales', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->unsignedSmallInteger('register_no');
            $table->unsignedBigInteger('receipt_no');
            $table->unsignedSmallInteger('item_count');
            $table->bigInteger('total')->default(0);
            $table->bigInteger('vat_total')->default(0);
            $table->unsignedTinyInteger('payment_method');
            $table->dateTime('created_at');
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('lt_sale_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 14, 3);
            $table->unsignedBigInteger('unit_price');
            $table->bigInteger('line_total');
            $table->bigInteger('vat_amount');
            $table->unsignedSmallInteger('vat_rate');
            $table->index(['tenant_id', 'sale_id']);
            $table->index(['tenant_id', 'product_id']);
        });

        Schema::create('lt_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedSmallInteger('location_id');
            $table->decimal('quantity', 14, 3);
            $table->unsignedTinyInteger('type');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->dateTime('created_at');
            $table->index(['tenant_id', 'product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lt_stock_movements');
        Schema::dropIfExists('lt_sale_items');
        Schema::dropIfExists('lt_sales');
        Schema::dropIfExists('lt_stock');
        Schema::dropIfExists('lt_products');
        Schema::dropIfExists('lt_registers');
        Schema::dropIfExists('lt_tenants');
    }
};
