<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('invoicing_own_documents')
            ->select('tenant_id', 'invoice_id')
            ->groupBy('tenant_id', 'invoice_id')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        if ($duplicates > 0) {
            throw new RuntimeException('Some invoices have more than one own document; resolve the duplicates before this migration runs.');
        }

        Schema::table('invoicing_own_documents', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'invoice_id'], 'own_documents_tenant_invoice_unique');
        });
    }

    public function down(): void {}
};
