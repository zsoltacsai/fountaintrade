<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');
            $table->string('lot_number', 64);
            $table->date('expires_on')->nullable();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'location_id', 'product_id', 'lot_number'], 'inventory_stock_lots_identity_unique');
            $table->index(['tenant_id', 'location_id', 'product_id', 'expires_on'], 'inventory_stock_lots_fefo_index');
            $table->index(['tenant_id', 'expires_on'], 'inventory_stock_lots_expiry_index');

            $table->foreign(['tenant_id', 'location_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_locations')
                ->restrictOnDelete();
        });

        Schema::create('inventory_stock_movement_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('movement_id')->constrained('inventory_stock_movements')->restrictOnDelete();
            $table->foreignId('lot_id')->constrained('inventory_stock_lots')->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->timestamps();

            $table->index(['tenant_id', 'movement_id'], 'inventory_stock_movement_lots_movement_index');
            $table->index(['tenant_id', 'lot_id'], 'inventory_stock_movement_lots_lot_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_movement_lots');
        Schema::dropIfExists('inventory_stock_lots');
    }
};
