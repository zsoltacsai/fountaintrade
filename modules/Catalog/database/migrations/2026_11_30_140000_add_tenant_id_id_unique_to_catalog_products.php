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
            $table->unique(['tenant_id', 'id']);
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('catalog_products', static function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'id']);
        }, OnlineAlgorithm::Inplace);
    }
};
