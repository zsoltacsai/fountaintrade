<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_completions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedInteger('sequence');
            $table->string('type', 16)->default('completion');
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->decimal('good_quantity', 12, 3)->default(0);
            $table->decimal('scrap_quantity', 12, 3)->default(0);
            $table->string('lot_number', 64)->nullable();
            $table->date('expires_on')->nullable();
            $table->string('operation_key', 64);
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'operation_key']);
            $table->unique(['tenant_id', 'order_id', 'sequence']);
            $table->unique(['tenant_id', 'reverses_id']);
            $table->index(['tenant_id', 'occurred_at', 'id'], 'manufacturing_completions_time_index');
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_orders')
                ->restrictOnDelete();
        });

        Schema::create('manufacturing_completion_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('completion_id');
            $table->string('kind', 16);
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 12, 3);
            $table->unsignedBigInteger('order_component_id')->nullable();
            $table->unsignedBigInteger('stock_movement_id');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'completion_id', 'id'], 'manufacturing_completion_lines_completion_index');
            $table->index(['tenant_id', 'product_id', 'completion_id'], 'manufacturing_completion_lines_product_index');
            $table->foreign(['tenant_id', 'completion_id'], 'manufacturing_lines_completion_foreign')
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_completions')
                ->restrictOnDelete();
        });

        Schema::create('manufacturing_completion_line_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('completion_line_id');
            $table->string('lot_number', 64);
            $table->date('expires_on')->nullable();
            $table->decimal('quantity', 12, 3);

            $table->index(['tenant_id', 'lot_number', 'completion_line_id'], 'manufacturing_completion_line_lots_lot_index');
            $table->foreign(['tenant_id', 'completion_line_id'], 'manufacturing_line_lots_line_foreign')
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_completion_lines')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_completion_line_lots');
        Schema::dropIfExists('manufacturing_completion_lines');
        Schema::dropIfExists('manufacturing_completions');
    }
};
