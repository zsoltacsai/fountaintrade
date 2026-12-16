<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_order_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 12, 3);
            $table->timestamps();

            $table->unique(['tenant_id', 'order_id', 'product_id'], 'manufacturing_order_reservations_unique');
            $table->index(['tenant_id', 'location_id', 'product_id'], 'manufacturing_order_reservations_stock_index');
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_orders')
                ->cascadeOnDelete();
        });

        DB::statement(
            'insert into manufacturing_order_reservations (tenant_id, order_id, location_id, product_id, quantity, created_at, updated_at) '
            .'select c.tenant_id, c.order_id, o.location_id, c.component_product_id, c.required_quantity - c.consumed_quantity, now(), now() '
            .'from manufacturing_order_components c '
            .'join manufacturing_orders o on o.tenant_id = c.tenant_id and o.id = c.order_id '
            ."where o.status in ('released', 'in_progress', 'partially_completed') and c.required_quantity > c.consumed_quantity"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_order_reservations');
    }
};
