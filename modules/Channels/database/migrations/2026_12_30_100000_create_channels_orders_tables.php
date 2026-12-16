<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->string('external_id', 64);
            $table->string('number', 64);
            $table->string('external_status', 32);
            $table->string('status', 20)->default('received');
            $table->json('attention')->nullable();
            $table->char('currency_code', 3);
            $table->bigInteger('net_total');
            $table->bigInteger('tax_total');
            $table->bigInteger('gross_total');
            $table->bigInteger('shipping_gross')->default(0);
            $table->bigInteger('discount_gross')->default(0);
            $table->boolean('prices_include_tax')->default(false);
            $table->timestamp('placed_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('external_modified_at');
            $table->string('external_revision', 64)->nullable();
            $table->char('content_hash', 64);
            $table->timestamp('last_fetched_at', 6);
            $table->unsignedInteger('version')->default(1);
            $table->text('buyer')->nullable();
            $table->text('buyer_note')->nullable();
            $table->string('payment_method_title', 120)->nullable();
            $table->boolean('changed_after_approval')->default(false);
            $table->string('source', 12);
            $table->timestamp('first_received_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'connection_id', 'external_id'], 'channels_orders_external');
            $table->unique(['tenant_id', 'id'], 'channels_orders_tenant_id');
            $table->index(['tenant_id', 'connection_id', 'status'], 'channels_orders_status');
            $table->index(['tenant_id', 'placed_at'], 'channels_orders_placed');
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::create('channels_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('external_line_id', 64);
            $table->string('kind', 12);
            $table->string('external_product_id', 64);
            $table->string('sku', 190)->nullable();
            $table->string('name', 255);
            $table->decimal('quantity', 18, 4);
            $table->bigInteger('unit_price_net');
            $table->bigInteger('unit_price_gross');
            $table->unsignedSmallInteger('vat_rate_basis_points')->nullable();
            $table->bigInteger('line_net');
            $table->bigInteger('line_tax');
            $table->bigInteger('line_gross');
            $table->unsignedBigInteger('link_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'external_line_id'], 'channels_order_lines_external');
            $table->index(['tenant_id', 'product_id'], 'channels_order_lines_product');
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_orders')
                ->cascadeOnDelete();
        });
    }

    public function down(): void {}
};
