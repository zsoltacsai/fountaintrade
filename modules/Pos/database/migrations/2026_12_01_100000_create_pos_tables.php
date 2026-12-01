<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->char('currency_code', 3);
            $table->string('payment_method', 16);
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->integer('paid_total');
            $table->integer('change_total');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'completed_at', 'id']);
            $table->index(['tenant_id', 'location_id', 'id']);
        });

        Schema::create('pos_sale_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->integer('unit_price_net');
            $table->integer('vat_rate_basis_points');
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->timestamps();

            $table->index(['tenant_id', 'sale_id', 'id']);
            $table->foreign(['tenant_id', 'sale_id'])
                ->references(['tenant_id', 'id'])
                ->on('pos_sales')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_lines');
        Schema::dropIfExists('pos_sales');
    }
};
