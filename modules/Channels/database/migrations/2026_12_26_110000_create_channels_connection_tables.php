<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channels_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('connector', 32);
            $table->string('name');
            $table->string('status', 24)->default('pending');
            $table->string('mode', 12)->default('shadow');
            $table->string('base_url', 500);
            $table->string('reported_url', 500)->nullable();
            $table->string('store_currency', 3)->nullable();
            $table->boolean('prices_include_tax')->nullable();
            $table->text('credentials')->nullable();
            $table->string('credentials_fingerprint', 16)->nullable();
            $table->timestamp('credentials_recorded_at')->nullable();
            $table->string('webhook_key_hash', 64)->nullable()->unique();
            $table->text('webhook_secrets')->nullable();
            $table->json('settings')->nullable();
            $table->unsignedBigInteger('fulfilment_location_id')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->unsignedSmallInteger('failure_count')->default(0);
            $table->timestamp('throttled_until')->nullable();
            $table->string('paused_reason', 48)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('channels_connection_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->unsignedBigInteger('location_id');
            $table->timestamps();

            $table->unique(['tenant_id', 'connection_id', 'location_id'], 'channels_connection_locations_unique');
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });

        Schema::create('channels_pairings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('connection_id');
            $table->string('code_hash', 64)->unique();
            $table->string('method', 12);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'connection_id', 'expires_at']);
            $table->foreign(['tenant_id', 'connection_id'])
                ->references(['tenant_id', 'id'])
                ->on('channels_connections')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channels_pairings');
        Schema::dropIfExists('channels_connection_locations');
        Schema::dropIfExists('channels_connections');
    }
};
