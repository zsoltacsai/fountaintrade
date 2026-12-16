<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_product_tombstones', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('sku', 64);
            $table->string('name');
            $table->string('type', 32);
            $table->timestamp('deleted_at')->nullable();

            $table->index(['tenant_id', 'deleted_at', 'product_id'], 'catalog_product_tombstones_cursor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_product_tombstones');
    }
};
