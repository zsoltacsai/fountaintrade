<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_privacy_requests', function (Blueprint $table): void {
            $table->timestamp('reminded_at')->nullable()->after('extended_until');
            $table->timestamp('overdue_notified_at')->nullable()->after('reminded_at');
        });
    }

    public function down(): void
    {
        Schema::table('core_privacy_requests', function (Blueprint $table): void {
            $table->dropColumn(['reminded_at', 'overdue_notified_at']);
        });
    }
};
