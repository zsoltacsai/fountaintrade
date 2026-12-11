<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_price_locks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $table->unsignedInteger('price_version');
            $table->char('currency', 3);
            $table->timestamp('locked_until');
            $table->string('source', 16);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('released_reason', 255)->nullable();
            $table->timestamps();

            $table->unique('tenant_id');
            $table->index('locked_until');
        });

        Schema::create('billing_referral_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 16)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('tenant_id');
        });

        Schema::create('billing_referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('link_id')->constrained('billing_referral_links')->restrictOnDelete();
            $table->foreignId('referrer_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('referee_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('status', 16);
            $table->string('reject_reason', 32)->nullable();
            $table->unsignedBigInteger('attributed_by')->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->string('referrer_reward', 16)->default('none');
            $table->string('referee_reward', 16)->default('none');
            $table->timestamps();

            $table->unique('referee_tenant_id');
            $table->index(['referrer_tenant_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_referrals');
        Schema::dropIfExists('billing_referral_links');
        Schema::dropIfExists('billing_price_locks');
    }
};
