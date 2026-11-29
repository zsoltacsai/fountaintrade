<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        OnlineSchema::table('core_tenant_user', function (Blueprint $table): void {
            $table->timestamp('last_selected_at')->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('core_tenant_user', function (Blueprint $table): void {
            $table->dropColumn('last_selected_at');
        }, OnlineAlgorithm::Instant);
    }
};
