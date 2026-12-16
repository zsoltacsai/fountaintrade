<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_hu_nav_pending_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('environment', 16);
            $table->longText('credentials');
            $table->unsignedBigInteger('revision')->default(1);
            $table->unsignedBigInteger('saved_by')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_attempt_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'environment'], 'invoicing_hu_nav_pending_unique');
        });
    }

    public function down(): void {}
};
