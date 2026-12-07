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
        OnlineSchema::table('core_consent_logs', function (Blueprint $table): void {
            $table->boolean('gpc')->default(false);
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('core_consent_logs', function (Blueprint $table): void {
            $table->dropColumn('gpc');
        }, OnlineAlgorithm::Instant);
    }
};
