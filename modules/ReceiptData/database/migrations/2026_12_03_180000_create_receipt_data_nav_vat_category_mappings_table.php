<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_data_nav_vat_category_mappings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('vat_rate_code', 32);
            $table->string('vat_treatment', 32);
            $table->date('core_rate_valid_from');
            $table->date('core_rate_valid_to')->nullable();
            $table->string('nav_category_name', 50);
            $table->date('nav_valid_from');
            $table->date('nav_valid_to')->nullable();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'vat_rate_code', 'core_rate_valid_from', 'nav_valid_from'], 'receipt_nav_vat_mapping_rate_period_unique');
            $table->index(['tenant_id', 'valid_from', 'valid_to'], 'receipt_nav_vat_mapping_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_data_nav_vat_category_mappings');
    }
};
