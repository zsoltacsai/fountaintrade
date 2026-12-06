<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_run_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->string('phase', 16);
            $table->unsignedInteger('row_number');
            $table->string('outcome', 16);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->char('key_hmac', 64)->nullable();
            $table->boolean('has_warning')->default(false);
            $table->json('issues')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['run_id', 'phase', 'row_number']);
            $table->index(['run_id', 'phase', 'key_hmac']);
            $table->index(['run_id', 'phase', 'outcome']);
            $table->index(['tenant_id', 'created_at']);
            $table->foreign(['tenant_id', 'run_id'])->references(['tenant_id', 'id'])->on('import_runs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_run_rows');
    }
};
