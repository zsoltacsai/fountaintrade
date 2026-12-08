<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_privacy_request_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('request_id')->constrained('core_privacy_requests')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->timestamp('sent_at');

            $table->unique(['request_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_privacy_request_reminders');
    }
};
