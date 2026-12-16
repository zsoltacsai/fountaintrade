<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->string('operation_key', 64)->nullable()->after('reference');
            $table->unique(['tenant_id', 'operation_key'], 'cash_movements_tenant_operation_key_unique');
        });
    }

    public function down(): void {}
};
