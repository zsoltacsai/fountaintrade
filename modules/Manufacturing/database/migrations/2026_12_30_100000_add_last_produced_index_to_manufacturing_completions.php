<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_completions', function (Blueprint $table): void {
            $table->index(['tenant_id', 'type', 'order_id', 'id'], 'manufacturing_completions_last_produced_index');
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_completions', function (Blueprint $table): void {
            $table->dropIndex('manufacturing_completions_last_produced_index');
        });
    }
};
