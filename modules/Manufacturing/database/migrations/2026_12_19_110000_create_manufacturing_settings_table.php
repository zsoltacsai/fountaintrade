<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('mode', 20)->default('simple');
            $table->unsignedBigInteger('default_location_id')->nullable();
            $table->unsignedSmallInteger('over_completion_basis_points')->default(0);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamps();

            $table->unique('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_settings');
    }
};
