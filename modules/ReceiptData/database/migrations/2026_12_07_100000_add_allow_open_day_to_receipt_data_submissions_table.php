<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipt_data_submissions', static function (Blueprint $table): void {
            $table->boolean('allow_open_day')->default(false)->after('requested_by');
        });
    }

    public function down(): void
    {
        Schema::table('receipt_data_submissions', static function (Blueprint $table): void {
            $table->dropColumn('allow_open_day');
        });
    }
};
