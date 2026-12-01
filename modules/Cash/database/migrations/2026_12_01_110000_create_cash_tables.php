<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_registers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('location_id');
            $table->string('name');
            $table->char('currency_code', 3);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'location_id']);
        });

        Schema::create('cash_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('register_id');
            $table->string('status', 16);
            $table->integer('opening_float');
            $table->integer('expected_cash')->default(0);
            $table->integer('counted_cash')->nullable();
            $table->integer('difference')->nullable();
            $table->unsignedBigInteger('opened_by')->nullable();
            $table->timestamp('opened_at');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'register_id', 'status']);
            $table->index(['tenant_id', 'opened_at']);

            $table->foreign(['tenant_id', 'register_id'])
                ->references(['tenant_id', 'id'])
                ->on('cash_registers')
                ->restrictOnDelete();
        });

        Schema::create('cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('session_id');
            $table->string('type', 16);
            $table->integer('amount');
            $table->string('reference', 64)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['tenant_id', 'session_id', 'id']);

            $table->foreign(['tenant_id', 'session_id'])
                ->references(['tenant_id', 'id'])
                ->on('cash_sessions')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
        Schema::dropIfExists('cash_registers');
    }
};
