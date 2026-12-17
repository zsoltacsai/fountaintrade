<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_own_exports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('type', 16);
            $table->string('status', 16);
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->string('range_kind', 8);
            $table->string('range_from', 64);
            $table->string('range_to', 64);
            $table->unsignedBigInteger('series_id')->nullable();
            $table->unsignedInteger('document_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('file_path', 255)->nullable();
            $table->char('file_sha256', 64)->nullable();
            $table->unsignedBigInteger('file_bytes')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamp('created_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->index(['tenant_id', 'created_at'], 'own_exports_tenant_created_idx');
            $table->index(['tenant_id', 'type', 'status'], 'own_exports_tenant_type_status_idx');
            $table->index(['status', 'expires_at'], 'own_exports_expiry_idx');
        });
    }

    public function down(): void {}
};
