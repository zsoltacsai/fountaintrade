<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('item_type', 16);
            $table->string('item_slug', 64);
            $table->char('currency', 3);
            $table->string('cycle', 16);
            $table->unsignedSmallInteger('price_version');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->string('status', 16);
            $table->timestamps();

            $table->unique(['item_type', 'item_slug', 'currency', 'cycle', 'price_version'], 'billing_prices_item_version_unique');
            $table->index(['status', 'price_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_prices');
    }
};
