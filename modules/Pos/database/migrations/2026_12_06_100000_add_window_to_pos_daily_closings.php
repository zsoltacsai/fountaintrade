<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->string('timezone', 64)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->timestamp('window_starts_at')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->timestamp('window_ends_at')->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->dropColumn('window_ends_at');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->dropColumn('window_starts_at');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_daily_closings', static function (Blueprint $table): void {
            $table->dropColumn('timezone');
        }, OnlineAlgorithm::Instant);
    }
};
