<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TENANT_ID_UNIQUE = 'own_documents_tenant_id_unique';

    private const string FOREIGN = 'own_documents_original_foreign';

    private const string CHAIN_UNIQUE = 'own_documents_chain_unique';

    public function up(): void
    {
        Schema::table('invoicing_own_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('original_document_id')->nullable();
            $table->unsignedInteger('modification_index')->nullable();
            $table->unique(['tenant_id', 'id'], self::TENANT_ID_UNIQUE);
            $table->unique(['tenant_id', 'original_document_id', 'modification_index'], self::CHAIN_UNIQUE);
        });

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('invoicing_own_documents', function (Blueprint $table): void {
                $table->foreign(['tenant_id', 'original_document_id'], self::FOREIGN)
                    ->references(['tenant_id', 'id'])
                    ->on('invoicing_own_documents')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoicing_own_documents') && DB::table('invoicing_own_documents')->whereNotNull('original_document_id')->exists()) {
            throw new RuntimeException('The invoicing_own_documents table holds corrective legal documents; the references to their originals are not dropped.');
        }

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('invoicing_own_documents', function (Blueprint $table): void {
                $table->dropForeign(self::FOREIGN);
            });
        }

        Schema::table('invoicing_own_documents', function (Blueprint $table): void {
            $table->dropUnique(self::CHAIN_UNIQUE);
            $table->dropUnique(self::TENANT_ID_UNIQUE);
            $table->dropColumn(['original_document_id', 'modification_index']);
        });
    }
};
