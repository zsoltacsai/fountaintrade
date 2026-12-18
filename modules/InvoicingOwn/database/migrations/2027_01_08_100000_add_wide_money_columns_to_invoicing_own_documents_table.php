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
        OnlineSchema::table('invoicing_own_documents', static function (Blueprint $table): void {
            $table->bigInteger('net_minor')->nullable();
            $table->bigInteger('tax_minor')->nullable();
            $table->bigInteger('gross_minor')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('invoicing_own_documents', static function (Blueprint $table): void {
            $table->integer('net_total')->nullable()->change();
            $table->integer('tax_total')->nullable()->change();
            $table->integer('gross_total')->nullable()->change();
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void {}
};
