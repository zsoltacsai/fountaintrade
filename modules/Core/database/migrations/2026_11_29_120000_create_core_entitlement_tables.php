<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 32)->unique();
            $table->string('name_hu', 120);
            $table->string('name_en', 120);
            $table->string('description_hu', 255)->default('');
            $table->string('description_en', 255)->default('');
            $table->boolean('is_public')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('prices');
            $table->json('default_limits');
            $table->json('default_modules');
            $table->json('default_features');
            $table->json('included_addons');
            $table->timestamps();
        });

        Schema::create('core_addons', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 32)->unique();
            $table->string('name_hu', 120);
            $table->string('name_en', 120);
            $table->string('description_hu', 255)->default('');
            $table->string('description_en', 255)->default('');
            $table->json('prices');
            $table->json('modules');
            $table->json('features');
            $table->json('limit_bonuses');
            $table->json('plan_limits');
            $table->timestamps();
        });

        Schema::create('core_tenant_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('core_plans')->restrictOnDelete();
            $table->json('addons');
            $table->json('limit_overrides')->nullable();
            $table->json('feature_overrides')->nullable();
            $table->string('changed_by', 191)->nullable();
            $table->string('changed_from', 191)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'plan_id']);
        });

        Schema::create('core_tenant_modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('module', 64);
            $table->boolean('enabled');
            $table->string('changed_by', 191)->nullable();
            $table->string('changed_from', 191)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'module']);
            $table->index(['tenant_id', 'enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_tenant_modules');
        Schema::dropIfExists('core_tenant_entitlements');
        Schema::dropIfExists('core_addons');
        Schema::dropIfExists('core_plans');
    }
};
