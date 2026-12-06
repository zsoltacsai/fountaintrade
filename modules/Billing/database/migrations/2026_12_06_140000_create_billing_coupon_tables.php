<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 16);
            $table->string('plan_grant_slug', 64)->nullable();
            $table->unsignedSmallInteger('plan_grant_months')->nullable();
            $table->json('countries')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('issued_to', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });

        Schema::create('billing_coupon_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('billing_coupons')->restrictOnDelete();
            $table->char('code_hash', 64)->unique();
            $table->char('code_hint', 4);
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('coupon_id');
        });

        Schema::create('billing_coupon_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('coupon_id')->constrained('billing_coupons')->restrictOnDelete();
            $table->foreignId('code_id')->constrained('billing_coupon_codes')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->timestamp('redeemed_at');
            $table->timestamps();

            $table->unique('code_id');
            $table->unique(['coupon_id', 'tenant_id']);
            $table->index(['tenant_id', 'redeemed_at']);
        });

        Schema::create('billing_platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->json('value');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_platform_settings');
        Schema::dropIfExists('billing_coupon_redemptions');
        Schema::dropIfExists('billing_coupon_codes');
        Schema::dropIfExists('billing_coupons');
    }
};
