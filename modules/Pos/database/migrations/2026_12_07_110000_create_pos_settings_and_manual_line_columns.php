<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_settings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('value', 255);
            $table->timestamps();

            $table->unique(['tenant_id', 'key'], 'pos_settings_tenant_key_unique');
        });

        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->boolean('is_manual')->default(false);
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_return_lines', static function (Blueprint $table): void {
            $table->boolean('is_manual')->default(false);
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->json('manual_summary')->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->dropColumn('manual_summary');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_return_lines', static function (Blueprint $table): void {
            $table->dropColumn('is_manual');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->dropColumn('is_manual');
        }, OnlineAlgorithm::Instant);

        Schema::dropIfExists('pos_settings');
    }
};
