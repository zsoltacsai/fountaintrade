<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_devices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id');
            $table->unsignedSmallInteger('device_number');
            $table->string('name', 120);
            $table->char('pairing_code_hash', 64)->nullable();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->char('token_hash', 64)->nullable();
            $table->unsignedBigInteger('paired_by')->nullable();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_contact_at')->nullable();
            $table->timestamp('session_started_at')->nullable();
            $table->timestamp('session_anchor_at')->nullable();
            $table->unsignedBigInteger('last_receipt_serial')->default(0);
            $table->unsignedBigInteger('last_device_sequence')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'device_number'], 'pos_devices_tenant_number_unique');
            $table->unique(['tenant_id', 'id']);
            $table->unique('token_hash', 'pos_devices_token_hash_unique');
            $table->index('pairing_code_hash', 'pos_devices_pairing_code_index');
            $table->index(['tenant_id', 'location_id']);
        });

        Schema::create('pos_offline_conflicts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('device_id');
            $table->unsignedBigInteger('location_id');
            $table->string('kind', 16);
            $table->char('client_uuid', 36);
            $table->unsignedBigInteger('device_sequence')->nullable();
            $table->string('reason', 48);
            $table->string('detail', 255)->nullable();
            $table->json('payload');
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('return_id')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_uuid'], 'pos_offline_conflicts_tenant_uuid_unique');
            $table->index(['tenant_id', 'status', 'id'], 'pos_offline_conflicts_status_index');
            $table->foreign(['tenant_id', 'device_id'])
                ->references(['tenant_id', 'id'])
                ->on('pos_devices')
                ->cascadeOnDelete();
        });

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->char('client_uuid', 36)->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedBigInteger('device_sequence')->nullable();
            $table->timestamp('device_completed_at')->nullable();
            $table->json('offline_flags')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'client_uuid'], 'pos_sales_tenant_client_uuid_unique');
            $table->index(['tenant_id', 'device_id', 'id'], 'pos_sales_tenant_device_index');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->char('client_uuid', 36)->nullable();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->unsignedBigInteger('device_sequence')->nullable();
            $table->timestamp('device_completed_at')->nullable();
            $table->json('offline_flags')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'client_uuid'], 'pos_returns_tenant_client_uuid_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->string('unknown_sku', 64)->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->dropColumn('unknown_sku');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->dropUnique('pos_returns_tenant_client_uuid_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->dropColumn(['client_uuid', 'device_id', 'device_sequence', 'device_completed_at', 'offline_flags']);
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropIndex('pos_sales_tenant_device_index');
            $table->dropUnique('pos_sales_tenant_client_uuid_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropColumn(['client_uuid', 'device_id', 'device_sequence', 'device_completed_at', 'offline_flags']);
        }, OnlineAlgorithm::Instant);

        Schema::dropIfExists('pos_offline_conflicts');
        Schema::dropIfExists('pos_devices');
    }
};
