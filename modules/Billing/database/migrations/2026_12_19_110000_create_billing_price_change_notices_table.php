<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('billing_price_change_notices')) {
            return;
        }

        Schema::create('billing_price_change_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $table->unsignedInteger('price_version');
            $table->string('plan_slug', 64);
            $table->string('cycle', 8);
            $table->char('currency', 3);
            $table->json('addons')->nullable();
            $table->unsignedBigInteger('old_amount_minor');
            $table->unsignedBigInteger('new_amount_minor');
            $table->timestamp('effective_at');
            $table->string('status', 16);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('scheduled_by')->nullable();
            $table->string('skip_reason', 32)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->unique(['subscription_id', 'price_version'], 'billing_pcn_subscription_version_unique');
            $table->index(['status', 'effective_at'], 'billing_pcn_status_effective_index');
            $table->index('tenant_id', 'billing_pcn_tenant_index');
        });
    }

    public function down(): void {}
};
