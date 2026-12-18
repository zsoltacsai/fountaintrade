<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicinghu_nav_outages', function (Blueprint $table): void {
            $table->id();
            $table->string('environment', 16);
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('scope_key', 64);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['scope_key', 'ended_at'], 'invoicinghu_nav_outages_scope_open');
            $table->index(['tenant_id', 'started_at'], 'invoicinghu_nav_outages_tenant_started');
        });
    }

    public function down(): void {}
};
