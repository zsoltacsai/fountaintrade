<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_thresholds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('min_quantity', 12, 3);
            $table->timestamps();

            $table->unique(['tenant_id', 'location_id', 'product_id'], 'inventory_stock_thresholds_unique');
            $table->index(['tenant_id', 'product_id']);

            $table->foreign(['tenant_id', 'location_id'])
                ->references(['tenant_id', 'id'])
                ->on('inventory_locations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_thresholds');
    }
};
