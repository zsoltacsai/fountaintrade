<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels_feed_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('format', 24);
            $table->string('locale', 2);
            $table->string('currency_code', 3);
            $table->string('link_template', 500);
            $table->string('image_template', 500);
            $table->boolean('only_in_stock')->default(false);
            $table->boolean('enabled')->default(true);
            $table->char('token_hash', 64);
            $table->timestamp('token_rotated_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'name'], 'channels_feed_profiles_name_unique');
            $table->unique('token_hash', 'channels_feed_profiles_token_unique');
        });
    }

    public function down(): void {}
};
