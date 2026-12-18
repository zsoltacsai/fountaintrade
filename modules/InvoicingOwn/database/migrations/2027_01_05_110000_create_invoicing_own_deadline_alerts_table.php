<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_own_deadline_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('report_id');
            $table->string('level', 16);
            $table->timestamp('clock_started_at');
            $table->json('delivered_to')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['report_id', 'level', 'clock_started_at'], 'invoicing_own_deadline_alerts_unique');
            $table->index('tenant_id');
            $table->foreign(['report_id', 'tenant_id'], 'invoicing_own_deadline_alerts_report_tenant_foreign')
                ->references(['id', 'tenant_id'])
                ->on('invoicing_own_tax_reports')
                ->cascadeOnDelete();
        });
    }

    public function down(): void {}
};
