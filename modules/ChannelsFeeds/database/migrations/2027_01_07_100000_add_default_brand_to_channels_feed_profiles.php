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
            $table->string('default_brand', 100)->nullable()->after('image_template');
        });
    }

    public function down(): void {}
};
