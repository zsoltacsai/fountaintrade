<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_api_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('active');
            $table->json('scope_ceiling');
            $table->unsignedInteger('daily_issue_limit')->default(200);
            $table->dateTime('expires_at');
            $table->string('reason', 500);
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->string('revoke_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('invoicing_api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grant_id')->constrained('invoicing_api_grants')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('key_id', 12)->unique();
            $table->char('secret_hash', 64);
            $table->string('name', 120);
            $table->string('client_key', 64);
            $table->json('scopes');
            $table->json('ip_allowlist')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->unsignedBigInteger('rotated_from_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['grant_id', 'revoked_at']);
        });

        Schema::create('invoicing_api_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('client_key', 64);
            $table->string('operation', 8);
            $table->string('idempotency_key', 128);
            $table->string('external_reference', 80)->nullable();
            $table->char('request_hash', 64);
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_key', 'operation', 'idempotency_key'], 'invoicing_api_requests_idempotency_unique');
            $table->unique(['tenant_id', 'client_key', 'external_reference'], 'invoicing_api_requests_reference_unique');
            $table->index(['tenant_id', 'invoice_id']);
            $table->foreign(['tenant_id', 'invoice_id'], 'invoicing_api_requests_invoice_foreign')
                ->references(['tenant_id', 'id'])
                ->on('invoicing_invoices')
                ->cascadeOnDelete();
        });

        Schema::create('invoicing_api_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('token_id');
            $table->char('key_id', 12);
            $table->string('method', 8);
            $table->string('route', 64);
            $table->unsignedSmallInteger('status');
            $table->string('error_code', 64)->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 120)->nullable();
            $table->char('request_id', 26);
            $table->unsignedInteger('duration_ms');
            $table->boolean('replayed')->default(false);
            $table->dateTime('occurred_at');

            $table->index(['tenant_id', 'occurred_at']);
            $table->index(['token_id', 'occurred_at']);
            $table->index(['grant_id', 'occurred_at']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_api_calls');
        Schema::dropIfExists('invoicing_api_requests');
        Schema::dropIfExists('invoicing_api_tokens');
        Schema::dropIfExists('invoicing_api_grants');
    }
};
