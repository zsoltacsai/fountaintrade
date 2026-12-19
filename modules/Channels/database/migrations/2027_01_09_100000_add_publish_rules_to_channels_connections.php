<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels_connections', function (Blueprint $table): void {
            $table->string('publish_scope', 8)->default('selected');
            $table->json('publish_category_ids')->nullable();
            $table->boolean('publish_auto')->default(false);
        });

        Schema::create('channels_publish_selections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained('channels_connections')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('mode', 7);
            $table->timestamps();

            $table->unique(['connection_id', 'product_id'], 'channels_publish_selections_unique');
            $table->index(['tenant_id', 'connection_id', 'mode'], 'channels_publish_selections_mode');
        });
    }

    public function down(): void {}
};
