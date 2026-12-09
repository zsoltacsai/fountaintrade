<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_provider_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('provider_subscription_ref', 191);
            $table->boolean('livemode')->default(false);
            $table->string('provider_status', 24);
            $table->timestamp('current_period_end')->nullable();
            $table->string('drift', 64)->nullable();
            $table->timestamp('last_reconciled_at')->nullable();
            $table->timestamps();

            $table->unique('subscription_id');
            $table->unique(['provider', 'provider_subscription_ref'], 'billing_provider_subscriptions_ref_unique');
            $table->index('tenant_id');
            $table->index('drift');
        });

        Schema::create('billing_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->string('provider_event_id', 191);
            $table->string('event_type', 32);
            $table->boolean('livemode')->default(false);
            $table->string('subscription_ref', 191)->nullable();
            $table->string('status', 16);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('error_code', 64)->nullable();
            $table->longText('payload')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_event_id'], 'billing_webhook_events_event_unique');
            $table->index(['status', 'received_at']);
            $table->index('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_webhook_events');
        Schema::dropIfExists('billing_provider_subscriptions');
    }
};
