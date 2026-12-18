<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicinghu_incoming_invoices', function (Blueprint $table): void {
            $table->string('supplier_address', 512)->nullable()->after('supplier_name');
        });
    }

    public function down(): void {}
};
