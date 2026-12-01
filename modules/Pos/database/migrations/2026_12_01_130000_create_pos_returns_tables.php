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
        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id']);
        }, OnlineAlgorithm::Inplace);

        Schema::create('pos_returns', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('location_id');
            $table->string('type', 16);
            $table->string('refund_method', 16);
            $table->char('currency_code', 3);
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('returned_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'sale_id', 'id']);
            $table->index(['tenant_id', 'returned_at', 'id']);
            $table->index(['tenant_id', 'location_id', 'id']);

            $table->foreign(['tenant_id', 'sale_id'])
                ->references(['tenant_id', 'id'])
                ->on('pos_sales')
                ->restrictOnDelete();
        });

        Schema::create('pos_return_lines', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('sale_line_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->integer('unit_price_net');
            $table->integer('vat_rate_basis_points');
            $table->integer('net_total');
            $table->integer('vat_total');
            $table->integer('gross_total');
            $table->timestamps();

            $table->index(['tenant_id', 'return_id', 'id']);
            $table->index(['tenant_id', 'sale_line_id', 'id']);

            $table->foreign(['tenant_id', 'return_id'])
                ->references(['tenant_id', 'id'])
                ->on('pos_returns')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'sale_line_id'])
                ->references(['tenant_id', 'id'])
                ->on('pos_sale_lines')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_return_lines');
        Schema::dropIfExists('pos_returns');

        OnlineSchema::table('pos_sale_lines', static function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'id']);
        }, OnlineAlgorithm::Inplace);
    }
};
