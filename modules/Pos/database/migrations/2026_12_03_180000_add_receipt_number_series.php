<?php

declare(strict_types=1);

use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_document_sequences', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('prefix', 30)->default('FT-');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();
        });

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->string('receipt_number', 50)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'receipt_number'], 'pos_sales_tenant_receipt_number_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->string('receipt_number', 50)->nullable();
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'receipt_number'], 'pos_returns_tenant_receipt_number_unique');
        }, OnlineAlgorithm::Inplace);
    }

    public function down(): void
    {
        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->dropUnique('pos_returns_tenant_receipt_number_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_returns', static function (Blueprint $table): void {
            $table->dropColumn('receipt_number');
        }, OnlineAlgorithm::Instant);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropUnique('pos_sales_tenant_receipt_number_unique');
        }, OnlineAlgorithm::Inplace);

        OnlineSchema::table('pos_sales', static function (Blueprint $table): void {
            $table->dropColumn('receipt_number');
        }, OnlineAlgorithm::Instant);

        Schema::dropIfExists('pos_document_sequences');
    }
};
