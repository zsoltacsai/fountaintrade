<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels_orders', function (Blueprint $table): void {
            $table->char('buyer_email_hash', 64)->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();

            $table->index(['tenant_id', 'buyer_email_hash'], 'channels_orders_buyer_email');
            $table->index(['tenant_id', 'customer_id'], 'channels_orders_customer');
        });
    }

    public function down(): void {}
};
