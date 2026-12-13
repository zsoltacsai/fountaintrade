<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_boms', function (Blueprint $table): void {
            $table->unsignedBigInteger('import_run_id')->nullable()->after('actor_id');
            $table->index(['tenant_id', 'import_run_id'], 'manufacturing_boms_import_run_index');
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_boms', function (Blueprint $table): void {
            $table->dropIndex('manufacturing_boms_import_run_index');
            $table->dropColumn('import_run_id');
        });
    }
};
