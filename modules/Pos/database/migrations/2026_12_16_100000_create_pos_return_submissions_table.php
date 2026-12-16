<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_return_submissions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('idempotency_key', 36);
            $table->char('request_hash', 64);
            $table->unsignedBigInteger('return_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['tenant_id', 'idempotency_key'], 'pos_return_submissions_tenant_key_unique');
            $table->index(['tenant_id', 'return_id'], 'pos_return_submissions_tenant_return_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_return_submissions');
    }
};
