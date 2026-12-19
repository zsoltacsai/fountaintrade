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
            $table->string('scope', 8)->default('all')->after('only_in_stock');
            $table->json('category_ids')->nullable()->after('scope');
            $table->unique(['tenant_id', 'id'], 'channels_feed_profiles_tenant_id_unique');
        });

        Schema::create('channels_feed_selections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('profile_id');
            $table->unsignedBigInteger('product_id');
            $table->string('mode', 7);
            $table->timestamps();

            $table->unique(['tenant_id', 'profile_id', 'product_id'], 'channels_feed_selections_unique');
            $table->index(['tenant_id', 'profile_id', 'mode'], 'channels_feed_selections_mode');
            $table->foreign(['tenant_id', 'profile_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_feed_profiles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void {}
};
