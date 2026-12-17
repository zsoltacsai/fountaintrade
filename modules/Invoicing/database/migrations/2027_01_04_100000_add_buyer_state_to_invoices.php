<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->string('buyer_state', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_invoices', function (Blueprint $table): void {
            $table->dropColumn('buyer_state');
        });
    }
};
