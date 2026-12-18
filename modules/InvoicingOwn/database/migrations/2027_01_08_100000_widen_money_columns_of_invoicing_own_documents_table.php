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
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('invoicing_own_documents', function (Blueprint $table): void {
            $table->bigInteger('net_total')->change();
            $table->bigInteger('tax_total')->change();
            $table->bigInteger('gross_total')->change();
        });
    }

    public function down(): void {}
};
