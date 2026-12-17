<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels_product_links', function (Blueprint $table): void {
            $table->timestamp('product_dirty_at')->nullable();
        });
    }

    public function down(): void {}
};
