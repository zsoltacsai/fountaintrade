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
            $table->foreignId('category_id')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->index(['tenant_id', 'category_id']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->foreign(['tenant_id', 'category_id'])
                ->references(['tenant_id', 'id'])
                ->on('catalog_categories');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'category_id']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'category_id']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropColumn('category_id');
        }, OnlineAlgorithm::Instant);
    }
};
