<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_takes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id');
            $table->string('status', 16);
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'location_id', 'status'], 'inventory_stock_takes_location_status_index');
            $table->index(['tenant_id', 'id'], 'inventory_stock_takes_recent_index');

            $table->foreign(['tenant_id', 'location_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_locations')
                ->restrictOnDelete();
        });

        Schema::create('inventory_stock_take_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('stock_take_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('expected_quantity', 12, 3);
            $table->decimal('counted_quantity', 12, 3);
            $table->decimal('applied_variance', 12, 3)->nullable();
            $table->unsignedBigInteger('movement_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'stock_take_id', 'product_id'], 'inventory_stock_take_lines_unique');
            $table->index(['tenant_id', 'product_id']);

            $table->foreign(['tenant_id', 'stock_take_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_stock_takes')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_take_lines');
        Schema::dropIfExists('inventory_stock_takes');
    }
};
