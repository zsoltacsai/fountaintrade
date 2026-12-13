<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_nav_technical_user_settings', function (Blueprint $table): void {
            $table->timestamp('credentials_changed_at')->nullable();
            $table->timestamp('credentials_verified_at')->nullable();
        });

        Schema::create('invoicing_nav_production_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->longText('credentials');
            $table->timestamp('credentials_changed_at')->nullable();
            $table->timestamp('credentials_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_nav_production_credentials');

        Schema::table('invoicing_nav_technical_user_settings', function (Blueprint $table): void {
            $table->dropColumn(['credentials_changed_at', 'credentials_verified_at']);
        });
    }
};
