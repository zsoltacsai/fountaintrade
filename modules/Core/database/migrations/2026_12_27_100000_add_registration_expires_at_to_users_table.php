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
        OnlineSchema::table('users', static function (Blueprint $table): void {
            $table->timestamp('registration_expires_at')->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('users', static function (Blueprint $table): void {
            $table->index('registration_expires_at');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('users', static function (Blueprint $table): void {
            $table->dropIndex(['registration_expires_at']);
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('users', static function (Blueprint $table): void {
            $table->dropColumn('registration_expires_at');
        }, OnlineAlgorithm::Instant);
    }
};
