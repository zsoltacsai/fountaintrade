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
        OnlineSchema::table('users', function (Blueprint $table): void {
            $table->string('locale', 16)->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('users', function (Blueprint $table): void {
            $table->dropColumn('locale');
        }, OnlineAlgorithm::Instant);
    }
};
