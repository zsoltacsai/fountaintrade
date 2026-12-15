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
            $table->index(['tenant_id', 'status', 'issued_at'], 'invoicing_invoices_report_index');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('invoicing_invoices', static function (Blueprint $table): void {
            $table->dropIndex('invoicing_invoices_report_index');
        }, OnlineAlgorithm::Inplace);
    }
};
