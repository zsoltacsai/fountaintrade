<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('target', 32);
            $table->string('status', 32);
            $table->string('phase', 16)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 8);
            $table->string('original_name', 120);
            $table->string('source_path')->nullable();
            $table->unsignedBigInteger('source_size');
            $table->char('source_sha256', 64);
            $table->string('format', 8);
            $table->string('encoding', 24)->nullable();
            $table->string('delimiter', 4)->nullable();
            $table->unsignedSmallInteger('header_row')->default(1);
            $table->json('mapping')->nullable();
            $table->char('mapping_hash', 64)->nullable();
            $table->char('validated_hash', 64)->nullable();
            $table->json('options')->nullable();
            $table->json('file_issues')->nullable();
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('current_row')->default(0);
            $table->unsignedInteger('rows_created')->default(0);
            $table->unsignedInteger('rows_updated')->default(0);
            $table->unsignedInteger('rows_unchanged')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->unsignedInteger('rows_failed')->default(0);
            $table->unsignedInteger('rows_warning')->default(0);
            $table->string('failure_code', 40)->nullable();
            $table->timestamp('cancel_requested_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('file_expires_at')->nullable();
            $table->timestamp('file_deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'target', 'source_sha256']);
            $table->index(['status', 'file_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
    }
};
