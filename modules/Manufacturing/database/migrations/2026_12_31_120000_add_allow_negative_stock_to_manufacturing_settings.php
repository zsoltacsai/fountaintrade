<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_settings', function (Blueprint $table): void {
            $table->boolean('allow_negative_stock')->default(false);
        });
    }

    public function down(): void {}
};
