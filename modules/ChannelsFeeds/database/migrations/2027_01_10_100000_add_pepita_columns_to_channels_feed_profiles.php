<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels_feed_profiles', function (Blueprint $table): void {
            $table->unsignedSmallInteger('shipping_delay_days')->nullable()->after('default_brand');
            $table->timestamp('full_fetched_at')->nullable()->after('token_rotated_at');
            $table->unsignedBigInteger('full_max_product_id')->nullable()->after('full_fetched_at');
        });
    }

    public function down(): void {}
};
