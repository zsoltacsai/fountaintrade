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
        OnlineSchema::table('sim_items', function (Blueprint $table): void {
            $table->string('name')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('sim_items', function (Blueprint $table): void {
            $table->string('title')->nullable()->change();
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('sim_items', function (Blueprint $table): void {
            $table->dropColumn('name');
        }, OnlineAlgorithm::Instant);
    }
};
