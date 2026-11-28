<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use App\Database\UnusedSince;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new #[UnusedSince('2.0.0')] class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('users', function (Blueprint $table): void {
            $table->dropColumn('name');
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('users', function (Blueprint $table): void {
            $table->string('name')->nullable();
        }, OnlineAlgorithm::Instant);
    }
};
