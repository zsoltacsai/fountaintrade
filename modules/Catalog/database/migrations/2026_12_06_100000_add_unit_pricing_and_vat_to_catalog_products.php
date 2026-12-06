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
        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->string('unit', 16)->nullable();
            $table->string('price_currency', 3)->nullable();
            $table->unsignedBigInteger('sale_price_net')->nullable();
            $table->unsignedBigInteger('sale_price_gross')->nullable();
            $table->unsignedBigInteger('purchase_price_net')->nullable();
            $table->string('vat_rate_code', 32)->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropColumn(['unit', 'price_currency', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate_code']);
        }, OnlineAlgorithm::Instant);
    }
};
