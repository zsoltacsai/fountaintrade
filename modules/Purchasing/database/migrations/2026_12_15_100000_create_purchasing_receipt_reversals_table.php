<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_receipt_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('receipt_id');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->timestamp('reversed_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_id']);
            $table->foreign(['tenant_id', 'receipt_id'])
                ->references(['tenant_id', 'id'])
                ->on('purchasing_receipts')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchasing_receipt_reversals');
    }
};
