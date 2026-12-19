<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipt_data_production_credentials', static function (Blueprint $table): void {
            $table->timestamp('verified_at')->nullable()->after('credentials');
            $table->unsignedBigInteger('saved_by')->nullable()->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('receipt_data_production_credentials', static function (Blueprint $table): void {
            $table->dropColumn(['verified_at', 'saved_by']);
        });
    }
};
