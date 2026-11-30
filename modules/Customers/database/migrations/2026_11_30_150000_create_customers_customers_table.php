<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers_customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 32);
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('tax_number', 32)->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('address_line')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'name']);
            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers_customers');
    }
};
