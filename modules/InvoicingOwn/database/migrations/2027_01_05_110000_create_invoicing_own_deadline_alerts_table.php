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
            $table->foreignId('report_id')->constrained('invoicing_own_tax_reports')->cascadeOnDelete();
            $table->string('level', 16);
            $table->timestamp('notified_at');
            $table->timestamps();

            $table->unique(['report_id', 'level'], 'invoicing_own_deadline_alerts_unique');
            $table->index('tenant_id');
        });
    }

    public function down(): void {}
};
