<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_own_tax_reports', function (Blueprint $table): void {
            $table->unique(['id', 'tenant_id'], 'invoicing_own_tax_reports_id_tenant_unique');
        });
    }

    public function down(): void {}
};
