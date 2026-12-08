<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    private const array TABLES = ['catalog_products', 'catalog_categories', 'catalog_brands'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            OnlineSchema::table($table, static function (Blueprint $table): void {
                $table->timestamp('deleted_at')->nullable();
            }, OnlineAlgorithm::Instant);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            OnlineSchema::table($table, static function (Blueprint $table): void {
                $table->dropColumn('deleted_at');
            }, OnlineAlgorithm::Instant);
        }
    }
};
