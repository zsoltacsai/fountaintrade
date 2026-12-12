<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_boms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->string('name')->nullable();
            $table->decimal('output_quantity', 12, 3);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('fulfilment', 20)->default('make_to_stock');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'product_id', 'version']);
            $table->index(['tenant_id', 'product_id', 'status', 'valid_from'], 'manufacturing_boms_active_index');
            $table->index(['tenant_id', 'status', 'id'], 'manufacturing_boms_status_index');
        });

        Schema::create('manufacturing_bom_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('bom_id');
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('component_product_id');
            $table->decimal('quantity', 12, 3);
            $table->unsignedSmallInteger('loss_basis_points')->default(0);
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'bom_id', 'component_product_id'], 'manufacturing_bom_lines_component_unique');
            $table->index(['tenant_id', 'component_product_id'], 'manufacturing_bom_lines_where_used_index');
            $table->foreign(['tenant_id', 'bom_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_boms')
                ->cascadeOnDelete();
        });

        Schema::create('manufacturing_bom_line_substitutes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('bom_line_id');
            $table->unsignedBigInteger('substitute_product_id');
            $table->decimal('ratio', 9, 4);
            $table->unsignedSmallInteger('priority')->default(1);
            $table->timestamps();

            $table->unique(['tenant_id', 'bom_line_id', 'substitute_product_id'], 'manufacturing_bom_line_substitutes_unique');
            $table->index(['tenant_id', 'substitute_product_id'], 'manufacturing_bom_line_substitutes_where_used_index');
            $table->foreign(['tenant_id', 'bom_line_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_bom_lines')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_bom_line_substitutes');
        Schema::dropIfExists('manufacturing_bom_lines');
        Schema::dropIfExists('manufacturing_boms');
    }
};
