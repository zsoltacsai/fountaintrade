<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoicing_own_settings', function (Blueprint $table): void {
            $table->timestamp('issuance_blocked_at')->nullable();
            $table->string('issuance_block_reason', 32)->nullable();
        });
    }

    public function down(): void {}
};
