<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_own_exports', function (Blueprint $table): void {
            $table->boolean('include_private_buyer_data')->nullable();
        });
    }

    public function down(): void {}
};
