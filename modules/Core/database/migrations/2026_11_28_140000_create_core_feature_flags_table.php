<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_feature_flags', function (Blueprint $table): void {
            $table->id();
            $table->string('flag', 120);
            $table->string('scope_type', 16);
            $table->string('scope_id', 64)->default('');
            $table->boolean('enabled');
            $table->string('changed_by', 191)->nullable();
            $table->string('changed_from', 191)->nullable();
            $table->timestamps();

            $table->unique(['flag', 'scope_type', 'scope_id']);
            $table->index(['scope_type', 'scope_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_feature_flags');
    }
};
