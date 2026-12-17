<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_own_activation_evidence', function (Blueprint $table): void {
            $table->string('program_name', 100)->nullable();
            $table->string('program_identifier', 100)->nullable();
            $table->string('program_version', 32)->nullable();
            $table->string('tenant_tax_number', 32)->nullable();
        });
    }

    public function down(): void {}
};
