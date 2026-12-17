<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicinghu_exchange_rate_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('basis', 16);
            $table->date('notified_on')->nullable();
            $table->unsignedBigInteger('declared_by')->nullable();
            $table->timestamp('declared_at');
            $table->timestamps();

            $table->unique('tenant_id', 'invoicinghu_rate_settings_tenant_unique');
        });
    }

    public function down(): void {}
};
