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
        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->integer('rounding_total')->default(0);
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->integer('rounding_total')->default(0);
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->dropColumn('rounding_total');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropColumn('rounding_total');
        }, OnlineAlgorithm::Instant);
    }
};
