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
            $table->string('tax_number_claim', 32)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('customers_customers', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'tax_number_claim'], 'customers_customers_tenant_tax_claim_unique');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('customers_customers', static function (Blueprint $table): void {
            $table->dropUnique('customers_customers_tenant_tax_claim_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('customers_customers', static function (Blueprint $table): void {
            $table->dropColumn('tax_number_claim');
        }, OnlineAlgorithm::Instant);
    }
};
