<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_own_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('prefix', 16);
            $table->string('pattern', 64);
            $table->unsignedTinyInteger('sequence_width');
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedBigInteger('next_sequence')->default(1);
            $table->date('last_issued_date')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('opened_by')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'prefix']);
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoicing_own_series');
    }
};
