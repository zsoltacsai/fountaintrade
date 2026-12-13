<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_bom_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('bom_id');
            $table->unsignedSmallInteger('line_no');
            $table->string('name', 120);
            $table->unsignedInteger('planned_minutes')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'bom_id', 'line_no'], 'manufacturing_bom_operations_line_unique');
            $table->foreign(['tenant_id', 'bom_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_boms')
                ->cascadeOnDelete();
        });

        Schema::create('manufacturing_order_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedSmallInteger('line_no');
            $table->string('name', 120);
            $table->unsignedInteger('planned_minutes')->default(0);
            $table->string('status', 16)->default('pending');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('actual_minutes')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'order_id', 'line_no'], 'manufacturing_order_operations_line_unique');
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_orders')
                ->cascadeOnDelete();
        });

        Schema::create('manufacturing_quality_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('completion_id')->nullable();
            $table->decimal('inspected_quantity', 12, 3);
            $table->decimal('accepted_quantity', 12, 3);
            $table->decimal('rejected_quantity', 12, 3);
            $table->string('note', 500)->nullable();
            $table->string('operation_key', 64);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'operation_key']);
            $table->index(['tenant_id', 'order_id', 'id'], 'manufacturing_quality_checks_order_index');
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_orders')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'completion_id'], 'manufacturing_quality_checks_completion_foreign')
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_completions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_quality_checks');
        Schema::dropIfExists('manufacturing_order_operations');
        Schema::dropIfExists('manufacturing_bom_operations');
    }
};
