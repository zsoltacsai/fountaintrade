<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('labor_rate_per_hour')->default(0);
            $table->unsignedBigInteger('overhead_rate_per_hour')->default(0);
        });

        Schema::table('manufacturing_boms', function (Blueprint $table): void {
            $table->unsignedInteger('labor_minutes')->nullable();
            $table->unsignedBigInteger('labor_cost_fixed')->nullable();
            $table->unsignedBigInteger('overhead_cost_fixed')->nullable();
        });

        Schema::table('manufacturing_completions', function (Blueprint $table): void {
            $table->char('currency_code', 3)->nullable();
            $table->bigInteger('material_cost')->default(0);
            $table->bigInteger('labor_cost')->default(0);
            $table->bigInteger('overhead_cost')->default(0);
            $table->bigInteger('by_product_credit')->default(0);
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->string('cost_source', 20)->default('none');
            $table->unsignedSmallInteger('cost_rule_version')->default(0);
            $table->boolean('cost_incomplete')->default(false);
        });

        Schema::table('manufacturing_orders', function (Blueprint $table): void {
            $table->char('currency_code', 3)->nullable();
            $table->bigInteger('material_cost')->default(0);
            $table->bigInteger('labor_cost')->default(0);
            $table->bigInteger('overhead_cost')->default(0);
            $table->bigInteger('by_product_credit')->default(0);
            $table->boolean('cost_incomplete')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_orders', function (Blueprint $table): void {
            $table->dropColumn(['currency_code', 'material_cost', 'labor_cost', 'overhead_cost', 'by_product_credit', 'cost_incomplete']);
        });
        Schema::table('manufacturing_completions', function (Blueprint $table): void {
            $table->dropColumn(['currency_code', 'material_cost', 'labor_cost', 'overhead_cost', 'by_product_credit', 'unit_cost', 'cost_source', 'cost_rule_version', 'cost_incomplete']);
        });
        Schema::table('manufacturing_boms', function (Blueprint $table): void {
            $table->dropColumn(['labor_minutes', 'labor_cost_fixed', 'overhead_cost_fixed']);
        });
        Schema::table('manufacturing_settings', function (Blueprint $table): void {
            $table->dropColumn(['labor_rate_per_hour', 'overhead_rate_per_hour']);
        });
    }
};
