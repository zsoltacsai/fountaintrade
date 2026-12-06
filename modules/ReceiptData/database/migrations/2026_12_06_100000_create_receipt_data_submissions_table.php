<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_data_submissions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('applicable_date');
            $table->string('currency_code', 3);
            $table->string('serial_number', 50);
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->string('status', 24);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->boolean('outcome_uncertain')->default(false);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->char('last_request_id', 36)->nullable();
            $table->string('nav_receipt_id', 50)->nullable();
            $table->string('error_code', 32)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'applicable_date'], 'receipt_data_submissions_tenant_date_unique');
            $table->index(['status', 'next_attempt_at'], 'receipt_data_submissions_due_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_data_submissions');
    }
};
