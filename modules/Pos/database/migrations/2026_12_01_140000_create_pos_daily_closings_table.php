<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_daily_closings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('closing_date');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('scope_key', 32);
            $table->char('currency_code', 3);
            $table->unsignedInteger('sales_count');
            $table->unsignedInteger('returns_count');
            $table->integer('sales_net_total');
            $table->integer('sales_vat_total');
            $table->integer('sales_gross_total');
            $table->integer('returns_net_total');
            $table->integer('returns_vat_total');
            $table->integer('returns_gross_total');
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->json('vat_breakdown');
            $table->json('payment_breakdown');
            $table->json('cash_summary');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('closed_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'closing_date', 'scope_key']);
            $table->index(['tenant_id', 'closing_date', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_daily_closings');
    }
};
