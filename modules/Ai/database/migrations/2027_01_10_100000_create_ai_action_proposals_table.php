<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_action_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('action', 48);
            $table->text('payload');
            $table->char('payload_hash', 64);
            $table->string('status', 12);
            $table->timestamp('expires_at');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('failure_reason', 40)->nullable();
            $table->unsignedBigInteger('result_id')->nullable();
            $table->string('request_id', 36);
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'status', 'expires_at'], 'ai_action_proposals_user_status');
            $table->index(['tenant_id', 'user_id', 'payload_hash'], 'ai_action_proposals_user_hash');
            $table->index(['status', 'expires_at'], 'ai_action_proposals_status_expiry');
            $table->index('updated_at', 'ai_action_proposals_updated');
        });
    }

    public function down(): void {}
};
