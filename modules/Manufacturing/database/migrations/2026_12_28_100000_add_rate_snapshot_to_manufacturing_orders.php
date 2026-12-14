<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('labor_rate_snapshot')->nullable();
            $table->unsignedBigInteger('overhead_rate_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_orders', function (Blueprint $table): void {
            $table->dropColumn(['labor_rate_snapshot', 'overhead_rate_snapshot']);
        });
    }
};
