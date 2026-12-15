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
            $table->index(['tenant_id', 'occurred_at', 'id'], 'cash_movements_tenant_occurred_index');
            $table->index(['tenant_id', 'session_id', 'occurred_at'], 'cash_movements_tenant_session_occurred_index');
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->dropIndex('cash_movements_tenant_session_occurred_index');
            $table->dropIndex('cash_movements_tenant_occurred_index');
        });
    }
};
