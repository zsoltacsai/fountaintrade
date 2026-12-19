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
            $table->string('additional_image_template', 500)->nullable()->after('image_template');
            $table->unsignedTinyInteger('additional_image_count')->default(0)->after('additional_image_template');
        });
    }

    public function down(): void {}
};
