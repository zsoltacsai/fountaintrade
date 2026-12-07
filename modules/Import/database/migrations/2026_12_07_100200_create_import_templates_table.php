<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('target', 32);
            $table->string('name', 80);
            $table->string('name_key', 80);
            $table->string('format', 8);
            $table->json('format_options');
            $table->json('mapping');
            $table->json('options');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'target', 'name_key']);
            $table->index(['tenant_id', 'target']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_templates');
    }
};
