<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_own_documents', function (Blueprint $table): void {
            $table->string('template_version', 32)->nullable();
            $table->string('renderer', 32)->nullable();
            $table->string('renderer_version', 32)->nullable();
            $table->string('appearance', 16)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('invoicing_own_documents') && DB::table('invoicing_own_documents')->exists()) {
            throw new RuntimeException('The invoicing_own_documents table holds issued legal documents; the recorded render versions are not dropped.');
        }

        Schema::table('invoicing_own_documents', function (Blueprint $table): void {
            $table->dropColumn(['template_version', 'renderer', 'renderer_version', 'appearance']);
        });
    }
};
