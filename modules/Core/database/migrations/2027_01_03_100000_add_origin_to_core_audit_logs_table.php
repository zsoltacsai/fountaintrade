<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core_audit_logs', function (Blueprint $table): void {
            $table->string('origin', 16)->default('ui')->after('actor_type');
            $table->index(['tenant_id', 'origin', 'occurred_at'], 'core_audit_logs_tenant_origin_occurred_index');
        });
    }

    public function down(): void {}
};
