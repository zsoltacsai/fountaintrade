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
            $table->string('provider_message_code', 64)->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->dropColumn('provider_message_code');
        }, OnlineAlgorithm::Instant);
    }
};
