<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels_outbound_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->unsignedBigInteger('link_id');
            $table->string('kind', 12);
            $table->string('status', 12)->default('dirty');
            $table->timestamp('dirty_at')->nullable();
            $table->timestamp('not_before')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error_code', 48)->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('claimed_by', 36)->nullable();
            $table->timestamp('claimed_until')->nullable();
            $table->string('computed_quantity', 32)->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'connection_id', 'link_id', 'kind'], 'channels_outbound_items_unique');
            $table->index(['tenant_id', 'connection_id', 'status', 'not_before', 'id'], 'channels_outbound_items_queue');
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::table('channels_connections', function (Blueprint $table): void {
            $table->unsignedSmallInteger('outbound_failures')->default(0)->after('failure_count');
            $table->timestamp('degraded_since')->nullable()->after('throttled_until');
            $table->timestamp('probe_at')->nullable()->after('degraded_since');
        });

        Schema::table('channels_product_links', function (Blueprint $table): void {
            $table->string('warning', 48)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('channels_product_links', function (Blueprint $table): void {
            $table->dropColumn('warning');
        });

        Schema::table('channels_connections', function (Blueprint $table): void {
            $table->dropColumn(['outbound_failures', 'degraded_since', 'probe_at']);
        });

        Schema::dropIfExists('channels_outbound_items');
    }
};
