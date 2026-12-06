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
        OnlineSchema::table('purchasing_suppliers', static function (Blueprint $table): void {
            $table->string('tax_number_key', 32)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('purchasing_suppliers', static function (Blueprint $table): void {
            $table->index(['tenant_id', 'tax_number_key']);
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('purchasing_suppliers', static function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'tax_number_key']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('purchasing_suppliers', static function (Blueprint $table): void {
            $table->dropColumn('tax_number_key');
        }, OnlineAlgorithm::Instant);
    }
};
