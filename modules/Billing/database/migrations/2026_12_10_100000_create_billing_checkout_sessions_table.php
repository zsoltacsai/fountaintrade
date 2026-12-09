<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_checkout_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->char('public_id', 26)->unique();
            $table->string('plan_slug', 64);
            $table->string('cycle', 8);
            $table->char('currency', 3);
            $table->json('addons')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedInteger('price_version');
            $table->string('status', 12);
            $table->string('provider', 32);
            $table->string('provider_session_ref', 191)->nullable();
            $table->boolean('livemode')->default(false);
            $table->unsignedBigInteger('pending_tenant_id')->nullable()->unique();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_checkout_sessions');
    }
};
