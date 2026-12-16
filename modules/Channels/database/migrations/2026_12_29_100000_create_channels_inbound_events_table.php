<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels_inbound_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->string('source', 12)->default('webhook');
            $table->string('delivery_id', 190);
            $table->char('body_hash', 64);
            $table->string('topic', 64);
            $table->string('resource_type', 32);
            $table->string('external_id', 64);
            $table->string('status', 12)->default('received');
            $table->timestamp('received_at');
            $table->timestamp('reread_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['connection_id', 'delivery_id'], 'channels_inbound_events_delivery');
            $table->index(['status', 'received_at'], 'channels_inbound_events_sweep');
            $table->index(['tenant_id', 'connection_id', 'received_at'], 'channels_inbound_events_recent');
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::table('channels_connections', function (Blueprint $table): void {
            $table->string('webhook_previous_key_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void {}
};
