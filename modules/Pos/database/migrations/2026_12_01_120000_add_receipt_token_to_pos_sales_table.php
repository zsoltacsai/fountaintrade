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
            $table->string('receipt_token', 64)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->unique('receipt_token');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropUnique(['receipt_token']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropColumn('receipt_token');
        }, OnlineAlgorithm::Instant);
    }
};
