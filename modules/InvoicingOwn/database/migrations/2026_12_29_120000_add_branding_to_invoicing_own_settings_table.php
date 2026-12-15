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
        Schema::create('invoicing_own_logos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('sha256', 64);
            $table->string('mime', 32);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->binary('contents');
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'sha256']);
        });

        Schema::table('invoicing_own_settings', function (Blueprint $table): void {
            $table->string('default_appearance', 16)->nullable();
            $table->string('footer_text', 500)->nullable();
            $table->char('logo_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('invoicing_own_logos') && DB::table('invoicing_own_logos')->exists()) {
            throw new RuntimeException('The invoicing_own_logos table holds logos referenced by issued documents and is not dropped.');
        }

        Schema::table('invoicing_own_settings', function (Blueprint $table): void {
            $table->dropColumn(['default_appearance', 'footer_text', 'logo_sha256']);
        });

        Schema::dropIfExists('invoicing_own_logos');
    }
};
