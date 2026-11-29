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
        OnlineSchema::table('users', function (Blueprint $table): void {
            $table->string('phone', 32)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 32)->nullable();
            $table->timestamp('privacy_accepted_at')->nullable();
            $table->string('privacy_version', 32)->nullable();
            $table->timestamp('newsletter_consent_at')->nullable();
        }, OnlineAlgorithm::Instant);
    }

    public function down(): void
    {
        OnlineSchema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'phone',
                'timezone',
                'terms_accepted_at',
                'terms_version',
                'privacy_accepted_at',
                'privacy_version',
                'newsletter_consent_at',
            ]);
        }, OnlineAlgorithm::Instant);
    }
};
