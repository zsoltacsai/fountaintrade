<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_bom_outputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('bom_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 12, 3);
            $table->unsignedSmallInteger('cost_share_basis_points')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'bom_id', 'product_id'], 'manufacturing_bom_outputs_unique');
            $table->index(['tenant_id', 'product_id'], 'manufacturing_bom_outputs_product_index');
            $table->foreign(['tenant_id', 'bom_id'], 'manufacturing_bom_outputs_bom_foreign')
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_boms')
                ->cascadeOnDelete();
        });

        Schema::table('manufacturing_completion_lines', function (Blueprint $table): void {
            $table->boolean('substitute')->default(false);
            $table->decimal('equivalent_quantity', 12, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_completion_lines', function (Blueprint $table): void {
            $table->dropColumn(['substitute', 'equivalent_quantity']);
        });
        Schema::dropIfExists('manufacturing_bom_outputs');
    }
};
