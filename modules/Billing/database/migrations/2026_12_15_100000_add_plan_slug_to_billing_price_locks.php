<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_price_locks', function (Blueprint $table): void {
            $table->string('plan_slug', 64)->nullable()->after('subscription_id');
        });
    }

    public function down(): void
    {
        Schema::table('billing_price_locks', function (Blueprint $table): void {
            $table->dropColumn('plan_slug');
        });
    }
};
