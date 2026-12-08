<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_privacy_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('type', 24);
            $table->string('status', 16);
            $table->string('subject_type', 48);
            $table->string('subject_id', 64);
            $table->string('regime', 16);
            $table->string('channel', 24);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamp('due_at');
            $table->timestamp('extended_until')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('rejection_reason', 48)->nullable();
            $table->json('outcome')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'due_at']);
            $table->index(['tenant_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_privacy_requests');
    }
};
