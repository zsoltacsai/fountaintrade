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
        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->string('vat_rate_code', 32)->nullable();
            $table->string('vat_treatment', 32)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_return_lines', static function (Blueprint $table): void {
            $table->string('vat_rate_code', 32)->nullable();
            $table->string('vat_treatment', 32)->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_return_lines', static function (Blueprint $table): void {
            $table->dropColumn(['vat_rate_code', 'vat_treatment']);
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->dropColumn(['vat_rate_code', 'vat_treatment']);
        }, OnlineAlgorithm::Instant);
    }
};
