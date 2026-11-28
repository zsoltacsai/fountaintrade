<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_vat_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('country_code', 2);
            $table->string('code', 32);
            $table->string('name_hu', 120);
            $table->string('name_en', 120);
            $table->unsignedInteger('rate_basis_points');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();

            $table->foreign('country_code')->references('code')->on('core_countries')->cascadeOnDelete();
            $table->unique(['country_code', 'code', 'valid_from']);
            $table->index(['country_code', 'code', 'valid_from', 'valid_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_vat_rates');
    }
};
