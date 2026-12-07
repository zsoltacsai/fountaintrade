<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('from_location_id');
            $table->unsignedBigInteger('to_location_id');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'id'], 'inventory_stock_transfers_recent_index');
            $table->index(['tenant_id', 'from_location_id']);
            $table->index(['tenant_id', 'to_location_id']);

            $table->foreign(['tenant_id', 'from_location_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_locations')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'to_location_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_locations')
                ->restrictOnDelete();
        });

        Schema::create('inventory_stock_transfer_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 12, 3);
            $table->unsignedBigInteger('out_movement_id');
            $table->unsignedBigInteger('in_movement_id');
            $table->timestamps();

            $table->unique(['tenant_id', 'transfer_id', 'product_id'], 'inventory_stock_transfer_lines_unique');
            $table->index(['tenant_id', 'product_id']);

            $table->foreign(['tenant_id', 'transfer_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_stock_transfers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_transfer_lines');
        Schema::dropIfExists('inventory_stock_transfers');
    }
};
