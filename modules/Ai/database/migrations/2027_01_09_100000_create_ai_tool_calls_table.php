<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_tool_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('surface', 12);
            $table->string('token_key_id', 12)->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('tool', 48);
            $table->string('risk', 16)->nullable();
            $table->char('arguments_hash', 64);
            $table->string('outcome', 12);
            $table->string('reason', 40)->nullable();
            $table->unsignedInteger('rows_returned')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('request_id', 36);
            $table->timestamp('occurred_at');

            $table->index(['tenant_id', 'occurred_at'], 'ai_tool_calls_tenant_time');
            $table->index(['tenant_id', 'user_id', 'occurred_at'], 'ai_tool_calls_user_time');
            $table->index('occurred_at', 'ai_tool_calls_time');
        });
    }

    public function down(): void {}
};
