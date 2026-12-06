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
            $table->string('profile', 64)->nullable()->after('sheets');
            $table->unsignedSmallInteger('profile_version')->nullable()->after('profile');
            $table->unsignedInteger('rows_profile_skipped')->default(0)->after('rows_skipped');
        });
    }

    public function down(): void
    {
        Schema::table('import_runs', function (Blueprint $table): void {
            $table->dropColumn(['profile', 'profile_version', 'rows_profile_skipped']);
        });
    }
};
