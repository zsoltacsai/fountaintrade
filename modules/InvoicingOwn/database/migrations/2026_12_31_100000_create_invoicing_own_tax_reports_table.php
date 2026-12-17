<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_own_tax_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('document_id')->unique();
            $table->char('country_code', 2);
            $table->string('status', 24);
            $table->string('resume_status', 24)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('checks')->default(0);
            $table->timestamp('due_at');
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('first_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('last_outcome_code', 64)->nullable();
            $table->json('message_codes')->nullable();
            $table->string('external_reference', 255)->nullable();
            $table->unsignedBigInteger('depends_on_report_id')->nullable();
            $table->timestamps();
            $table->foreign('depends_on_report_id')->references('id')->on('invoicing_own_tax_reports')->restrictOnDelete();
            $table->index(['status', 'next_attempt_at']);
            $table->index(['tenant_id', 'status']);
            $table->index('depends_on_report_id');
        });
    }

    public function down(): void {}
};
