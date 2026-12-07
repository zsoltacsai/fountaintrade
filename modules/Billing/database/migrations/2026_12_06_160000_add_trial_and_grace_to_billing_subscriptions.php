<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->timestamp('trial_ends_at')->nullable()->after('canceled_at');
            $table->timestamp('grace_ends_at')->nullable()->after('trial_ends_at');
            $table->timestamp('read_only_since')->nullable()->after('grace_ends_at');

            $table->index(['status', 'trial_ends_at']);
            $table->index(['status', 'grace_ends_at']);
        });

        Schema::create('billing_trial_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('kind', 8);
            $table->char('identity_hash', 64);
            $table->timestamp('claimed_at');
            $table->timestamp('retain_until');
            $table->timestamps();

            $table->unique(['kind', 'identity_hash']);
            $table->index('tenant_id');
        });

        Schema::create('billing_notice_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained('billing_subscriptions')->restrictOnDelete();
            $table->string('notice_key', 96);
            $table->timestamp('sent_at');

            $table->unique(['subscription_id', 'notice_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_notice_logs');
        Schema::dropIfExists('billing_trial_claims');

        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->dropIndex(['status', 'trial_ends_at']);
            $table->dropIndex(['status', 'grace_ends_at']);
            $table->dropColumn(['trial_ends_at', 'grace_ends_at', 'read_only_since']);
        });
    }
};
