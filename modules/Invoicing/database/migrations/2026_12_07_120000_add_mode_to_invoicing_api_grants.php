<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_api_grants', function (Blueprint $table): void {
            $table->string('mode', 8)->default('sandbox')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('invoicing_api_grants', function (Blueprint $table): void {
            $table->dropColumn('mode');
        });
    }
};
