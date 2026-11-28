<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug', 191)->unique();
            $table->char('country_code', 2)->default('HU');
            $table->char('currency_code', 3)->default('HUF');
            $table->string('status', 32)->default('active')->index();
            $table->json('settings')->nullable();
            $table->mediumText('secrets')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
