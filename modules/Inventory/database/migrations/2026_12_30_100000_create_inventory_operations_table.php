<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('operation_key', 64);
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('result_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'operation_key'], 'inventory_operations_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_operations');
    }
};
