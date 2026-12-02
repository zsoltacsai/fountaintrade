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
        Schema::table('core_vat_rates', function (Blueprint $table): void {
            $table->string('treatment', 32)->default('unclassified');
        });

        DB::table('core_vat_rates')->where('code', 'standard')->update(['treatment' => 'standard']);
        DB::table('core_vat_rates')->where('code', 'like', 'reduced%')->update(['treatment' => 'reduced']);
        DB::table('core_vat_rates')->where('country_code', 'HU')->where('code', 'zero')->update(['treatment' => 'zero_rated']);
        DB::table('core_vat_rates')->where('country_code', 'HU')->where('code', 'aam')->update(['treatment' => 'subject_exempt']);
        DB::table('core_vat_rates')->where('country_code', 'HU')->where('code', 'tam')->update(['treatment' => 'activity_exempt']);
        DB::table('core_vat_rates')->where('country_code', 'US')->where('code', 'exempt')->update(['treatment' => 'not_applicable']);
    }

    public function down(): void
    {
        Schema::table('core_vat_rates', function (Blueprint $table): void {
            $table->dropColumn('treatment');
        });
    }
};
