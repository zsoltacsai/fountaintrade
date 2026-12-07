<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_runs', function (Blueprint $table): void {
            $table->unsignedInteger('rows_reverted')->default(0)->after('rows_warning');
            $table->unsignedInteger('rows_revert_skipped')->default(0)->after('rows_reverted');
            $table->foreignId('reverted_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('revert_started_at')->nullable()->after('finished_at');
            $table->timestamp('reverted_at')->nullable()->after('revert_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('import_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reverted_by');
            $table->dropColumn(['rows_reverted', 'rows_revert_skipped', 'revert_started_at', 'reverted_at']);
        });
    }
};
