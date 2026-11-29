<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('guard_name', 64);
            $table->timestamps();

            $table->unique(['name', 'guard_name']);
        });

        Schema::create('core_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('tenant_scope')->storedAs('coalesce(`tenant_id`, 0)');
            $table->string('name', 64);
            $table->string('guard_name', 64);
            $table->timestamps();

            $table->unique(['tenant_scope', 'name', 'guard_name']);
        });

        Schema::create('core_model_has_permissions', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('core_permissions')->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            $table->primary(['tenant_id', 'permission_id', 'model_id', 'model_type'], 'core_model_has_permissions_primary');
            $table->index(['model_id', 'model_type'], 'core_model_has_permissions_model_index');
        });

        Schema::create('core_model_has_roles', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('core_roles')->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            $table->primary(['tenant_id', 'role_id', 'model_id', 'model_type'], 'core_model_has_roles_primary');
            $table->index(['model_id', 'model_type', 'tenant_id'], 'core_model_has_roles_model_index');
        });

        Schema::create('core_role_has_permissions', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('core_permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('core_roles')->cascadeOnDelete();

            $table->primary(['permission_id', 'role_id'], 'core_role_has_permissions_primary');
            $table->index('role_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_role_has_permissions');
        Schema::dropIfExists('core_model_has_roles');
        Schema::dropIfExists('core_model_has_permissions');
        Schema::dropIfExists('core_roles');
        Schema::dropIfExists('core_permissions');
    }
};
