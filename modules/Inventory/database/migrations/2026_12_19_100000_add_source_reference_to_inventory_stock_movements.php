<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->string('source_type', 64)->nullable()->after('actor_id');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');

            $table->index(['tenant_id', 'source_type', 'source_id'], 'inventory_stock_movements_source_index');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->dropIndex('inventory_stock_movements_source_index');
            $table->dropColumn(['source_type', 'source_id']);
        });
    }
};
