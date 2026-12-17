<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('attempt_of_delivery_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('channel', 16)->default('email');
            $table->string('status', 16);
            $table->string('tracking', 16)->nullable();
            $table->text('recipient')->nullable();
            $table->char('recipient_hash', 64)->nullable();
            $table->text('message')->nullable();
            $table->string('subject', 190);
            $table->string('locale', 8);
            $table->string('provider_message_id', 128)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestamp('queued_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('recipient_cleared_at')->nullable();
            $table->index(['tenant_id', 'invoice_id'], 'invoicing_deliveries_invoice_idx');
            $table->index(['tenant_id', 'queued_at'], 'invoicing_deliveries_tenant_queued_idx');
            $table->index('queued_at', 'invoicing_deliveries_queued_idx');
            $table->index('provider_message_id', 'invoicing_deliveries_provider_idx');
        });

        Schema::create('invoicing_delivery_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('delivery_id');
            $table->string('type', 16);
            $table->string('provider_event_id', 128)->nullable();
            $table->string('detail', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');
            $table->unique('provider_event_id', 'invoicing_delivery_events_provider_unique');
            $table->index(['tenant_id', 'delivery_id'], 'invoicing_delivery_events_delivery_idx');
        });

        Schema::create('invoicing_delivery_blocks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->char('recipient_hash', 64);
            $table->string('reason', 16);
            $table->unsignedBigInteger('delivery_id')->nullable();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'recipient_hash'], 'invoicing_delivery_blocks_unique');
        });
    }

    public function down(): void {}
};
