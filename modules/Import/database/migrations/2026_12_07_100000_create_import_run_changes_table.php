<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_run_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->unsignedInteger('row_number');
            $table->unsignedBigInteger('entity_id');
            $table->string('action', 8);
            $table->longText('before');
            $table->char('after_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('reverted_at')->nullable();
            $table->string('revert_outcome', 8)->nullable();
            $table->string('revert_reason', 32)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['run_id', 'row_number']);
            $table->index(['run_id', 'revert_outcome', 'row_number']);
            $table->index('expires_at');
            $table->foreign(['tenant_id', 'run_id'])->references(['tenant_id', 'id'])->on('import_runs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_run_changes');
    }
};
