<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_price_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('price_currency', 3)->nullable();
            $table->unsignedBigInteger('sale_price_net')->nullable();
            $table->unsignedBigInteger('sale_price_gross')->nullable();
            $table->unsignedBigInteger('purchase_price_net')->nullable();
            $table->string('vat_rate_code', 32)->nullable();
            $table->string('source', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('import_run_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'product_id', 'id'], 'catalog_price_history_product_index');

            $table->foreign(['tenant_id', 'product_id'])
                ->references(['tenant_id', 'id'])
                ->on('catalog_products')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_price_history');
    }
};
