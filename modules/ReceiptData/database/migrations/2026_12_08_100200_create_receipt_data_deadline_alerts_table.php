<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_data_deadline_alerts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('applicable_date');
            $table->string('level', 16);
            $table->timestamp('notified_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'applicable_date', 'level'], 'receipt_data_deadline_alerts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_data_deadline_alerts');
    }
};
