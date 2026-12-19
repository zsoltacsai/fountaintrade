<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_categories', function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_category_id')->nullable()->after('name');
            $table->index(['tenant_id', 'parent_category_id']);
        });
    }

    public function down(): void {}
};
