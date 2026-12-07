<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->foreignId('brand_id')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->index(['tenant_id', 'brand_id']);
        }, OnlineAlgorithm::Inplace);

        DB::statement('SET SESSION foreign_key_checks = 0');

        try {
            OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
                $table->foreign(['tenant_id', 'brand_id'])
                    ->references(['tenant_id', 'id'])
                    ->on('catalog_brands');
            }, OnlineAlgorithm::Inplace);
        } finally {
            DB::statement('SET SESSION foreign_key_checks = 1');
        }
    }

    public function down(): void
    {
        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'brand_id']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'brand_id']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropColumn('brand_id');
        }, OnlineAlgorithm::Instant);
    }
};
