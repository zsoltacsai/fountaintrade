<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_own_activation_evidence', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('event', 16);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('profile_version', 32)->nullable();
            $table->string('declarations_version', 32)->nullable();
            $table->json('declarations')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'occurred_at'], 'own_activation_evidence_tenant_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_own_activation_evidence');
    }
};
