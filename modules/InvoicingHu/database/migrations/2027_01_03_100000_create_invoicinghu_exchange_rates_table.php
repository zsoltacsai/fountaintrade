<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicinghu_exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 8);
            $table->string('currency', 3);
            $table->date('rate_date');
            $table->decimal('rate', 18, 8);
            $table->timestamps();

            $table->unique(['source', 'currency', 'rate_date'], 'invoicinghu_rates_unique');
            $table->index(['source', 'rate_date'], 'invoicinghu_rates_date_index');
        });
    }

    public function down(): void {}
};
