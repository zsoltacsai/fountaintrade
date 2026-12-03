<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_billingo_settings', function (Blueprint $table): void {
            $table->char('seller_verification_fingerprint', 64)->nullable();
            $table->timestamp('seller_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_billingo_settings', function (Blueprint $table): void {
            $table->dropColumn(['seller_verification_fingerprint', 'seller_verified_at']);
        });
    }
};
