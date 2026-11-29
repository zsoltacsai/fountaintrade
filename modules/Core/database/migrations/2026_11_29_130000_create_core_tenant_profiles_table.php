<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_tenant_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('company_type', 32);
            $table->string('legal_name');
            $table->string('short_name', 120)->nullable();
            $table->string('tax_number', 64)->nullable();
            $table->string('group_tax_number', 64)->nullable();
            $table->string('eu_vat_number', 32)->nullable();
            $table->string('registration_number', 64)->nullable();
            $table->string('statistical_code', 32)->nullable();
            $table->string('vat_status', 32);
            $table->char('headquarters_country', 2);
            $table->string('headquarters_postal_code', 20);
            $table->string('headquarters_city', 120);
            $table->string('headquarters_street_name', 150);
            $table->string('headquarters_street_type', 64)->nullable();
            $table->string('headquarters_house_number', 64)->nullable();
            $table->string('headquarters_state', 64)->nullable();
            $table->string('mailing_address', 500)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_account', 64)->nullable();
            $table->string('iban', 34)->nullable();
            $table->string('swift', 11)->nullable();
            $table->string('contact_name');
            $table->string('contact_email');
            $table->string('contact_phone', 32)->nullable();
            $table->string('invoice_notification_email');
            $table->string('default_payment_method', 32)->default('transfer');
            $table->unsignedSmallInteger('default_payment_terms_days')->default(8);
            $table->string('timezone', 64)->default('Europe/Budapest');
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_tenant_profiles');
    }
};
