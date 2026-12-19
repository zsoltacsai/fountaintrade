<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('billing_subscriptions', 'addons')) {
            return;
        }

        Schema::table('billing_subscriptions', function (Blueprint $table): void {
            $table->json('addons')->nullable()->after('plan_slug');
        });
    }

    public function down(): void {}
};
