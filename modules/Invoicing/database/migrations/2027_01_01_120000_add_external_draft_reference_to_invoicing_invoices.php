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
        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->string('external_source', 32)->nullable();
            $table->string('external_reference', 80)->nullable();
            $table->char('external_hash', 64)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'external_source', 'external_reference'], 'invoicing_invoices_external_unique');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void {}
};
