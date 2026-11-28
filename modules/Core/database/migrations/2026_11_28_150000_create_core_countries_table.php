<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_countries', function (Blueprint $table): void {
            $table->char('code', 2)->primary();
            $table->string('name_hu', 120);
            $table->string('name_en', 120);
            $table->char('default_currency', 3);
            $table->string('default_locale', 16);
            $table->string('default_timezone', 64);
            $table->string('capability_level', 24);
            $table->json('tax_id_format')->nullable();
            $table->json('address_format')->nullable();
            $table->timestamps();

            $table->index('capability_level');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_countries');
    }
};
