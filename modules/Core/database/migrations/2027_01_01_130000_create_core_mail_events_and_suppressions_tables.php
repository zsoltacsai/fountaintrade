<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_mail_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_event_id', 128)->unique();
            $table->string('provider_message_id', 128);
            $table->string('reference', 128)->nullable();
            $table->string('status', 16);
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');
            $table->index('provider_message_id', 'core_mail_events_message_idx');
            $table->index('created_at', 'core_mail_events_created_idx');
        });

        Schema::create('core_mail_suppressions', function (Blueprint $table): void {
            $table->id();
            $table->char('address_hash', 64)->unique();
            $table->string('reason', 16);
            $table->string('provider_event_id', 128);
            $table->timestamp('created_at');
        });
    }

    public function down(): void {}
};
