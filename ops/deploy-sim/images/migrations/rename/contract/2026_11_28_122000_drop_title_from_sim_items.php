<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use App\Database\UnusedSince;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new #[UnusedSince('2.2.1')] class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('sim_items', function (Blueprint $table): void {
            $table->dropColumn('title');
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('sim_items', function (Blueprint $table): void {
            $table->string('title')->nullable();
        }, OnlineAlgorithm::Instant);
    }
};
