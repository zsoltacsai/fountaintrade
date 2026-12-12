<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_order_sequences', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('next_number');
        });

        Schema::create('manufacturing_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            $table->string('status', 24)->default('planned');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('bom_id')->nullable();
            $table->unsignedInteger('bom_version')->nullable();
            $table->unsignedBigInteger('location_id');
            $table->decimal('planned_quantity', 12, 3);
            $table->decimal('completed_quantity', 12, 3)->default(0);
            $table->decimal('scrapped_quantity', 12, 3)->default(0);
            $table->date('due_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('close_reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status', 'due_on', 'id'], 'manufacturing_orders_status_index');
            $table->index(['tenant_id', 'product_id', 'id'], 'manufacturing_orders_product_index');
            $table->index(['tenant_id', 'location_id', 'status'], 'manufacturing_orders_location_index');
            $table->foreign(['tenant_id', 'bom_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_boms')
                ->restrictOnDelete();
        });

        Schema::create('manufacturing_order_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('component_product_id');
            $table->decimal('required_quantity', 12, 3);
            $table->decimal('consumed_quantity', 12, 3)->default(0);
            $table->unsignedSmallInteger('loss_basis_points')->default(0);
            $table->unsignedBigInteger('bom_line_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'order_id', 'component_product_id'], 'manufacturing_order_components_unique');
            $table->index(['tenant_id', 'component_product_id', 'order_id'], 'manufacturing_order_components_product_index');
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])
                ->on('manufacturing_orders')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_order_components');
        Schema::dropIfExists('manufacturing_orders');
        Schema::dropIfExists('manufacturing_order_sequences');
    }
};
