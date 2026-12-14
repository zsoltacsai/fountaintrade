<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels_product_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->unsignedBigInteger('product_id');
            $table->string('external_id', 64)->nullable();
            $table->string('external_parent_id', 64)->nullable();
            $table->string('external_sku', 190)->nullable();
            $table->string('status', 16);
            $table->string('publish_key', 36)->nullable();
            $table->timestamp('publish_claimed_until')->nullable();
            $table->unsignedSmallInteger('publish_attempts')->default(0);
            $table->string('stock_synced_hash', 64)->nullable();
            $table->string('price_synced_hash', 64)->nullable();
            $table->string('product_synced_hash', 64)->nullable();
            $table->timestamp('stock_synced_at')->nullable();
            $table->timestamp('price_synced_at')->nullable();
            $table->string('matched_by', 12);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'connection_id', 'product_id'], 'channels_links_product_unique');
            $table->unique(['tenant_id', 'connection_id', 'external_id'], 'channels_links_external_unique');
            $table->unique(['tenant_id', 'connection_id', 'publish_key'], 'channels_links_publish_unique');
            $table->index(['tenant_id', 'product_id']);
            $table->index(['tenant_id', 'connection_id', 'status', 'id'], 'channels_links_status_index');
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::create('channels_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->string('stream', 12);
            $table->string('trigger', 12);
            $table->string('status', 12);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('items_total')->default(0);
            $table->unsignedInteger('items_ok')->default(0);
            $table->unsignedInteger('items_failed')->default(0);
            $table->string('cursor', 255)->nullable();
            $table->string('error_code', 48)->nullable();
            $table->json('summary')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'connection_id', 'stream', 'started_at'], 'channels_runs_stream_index');
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::create('channels_sync_cursors', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->string('stream', 12);
            $table->string('cursor', 255)->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->primary(['tenant_id', 'connection_id', 'stream']);
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::create('channels_link_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('run_id');
            $table->string('external_id', 64);
            $table->string('external_parent_id', 64)->nullable();
            $table->string('external_sku', 190)->nullable();
            $table->string('name', 500);
            $table->string('bucket', 12);
            $table->string('reason', 24)->nullable();
            $table->unsignedBigInteger('matched_product_id')->nullable();
            $table->string('matched_by', 12)->nullable();
            $table->string('decision', 12)->default('pending');
            $table->timestamp('created_at')->nullable();

            $table->unique(['tenant_id', 'run_id', 'external_id'], 'channels_candidates_external_unique');
            $table->index(['tenant_id', 'run_id', 'bucket', 'id'], 'channels_candidates_bucket_index');
            $table->index(['tenant_id', 'run_id', 'external_sku'], 'channels_candidates_sku_index');
            $table->index(['tenant_id', 'run_id', 'matched_product_id'], 'channels_candidates_product_index');
            $table->foreign(['tenant_id', 'run_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_sync_runs')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels_link_candidates');
        Schema::dropIfExists('channels_sync_cursors');
        Schema::dropIfExists('channels_sync_runs');
        Schema::dropIfExists('channels_product_links');
    }
};
