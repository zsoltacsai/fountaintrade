<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_own_tax_reports', function (Blueprint $table): void {
            $table->unsignedSmallInteger('resubmissions')->default(0);
            $table->timestamp('last_resubmitted_at')->nullable();
        });
    }

    public function down(): void {}
};
