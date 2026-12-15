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
        OnlineSchema::table('customers_customers', static function (Blueprint $table): void {
            $table->timestamp('anonymized_at')->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('customers_customers', static function (Blueprint $table): void {
            $table->dropColumn('anonymized_at');
        }, OnlineAlgorithm::Instant);
    }
};
