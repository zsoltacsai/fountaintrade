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
            $table->string('environment', 16)->default('sandbox')->after('applicable_date');
        });
    }

    public function down(): void
    {
        Schema::table('receipt_data_submissions', static function (Blueprint $table): void {
            $table->dropColumn('environment');
        });
    }
};
