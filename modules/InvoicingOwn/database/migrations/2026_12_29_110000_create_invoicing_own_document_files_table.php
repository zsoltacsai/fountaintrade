<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoicing_own_document_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('document_id')->unique()->constrained('invoicing_own_documents')->restrictOnDelete();
            $table->char('sha256', 64);
            $table->char('sha3_512', 128);
            $table->unsignedInteger('bytes');
            $table->timestamp('rendered_at');
            $table->string('renderer', 32);
            $table->string('renderer_version', 32);
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'rendered_at']);
        });

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER invoicing_own_document_files_no_update BEFORE UPDATE ON invoicing_own_document_files FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An own document file is immutable.'");
            DB::unprepared("CREATE TRIGGER invoicing_own_document_files_no_delete BEFORE DELETE ON invoicing_own_document_files FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An own document file is immutable.'");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER invoicing_own_document_files_no_update BEFORE UPDATE ON invoicing_own_document_files BEGIN SELECT RAISE(ABORT, 'An own document file is immutable.'); END");
            DB::unprepared("CREATE TRIGGER invoicing_own_document_files_no_delete BEFORE DELETE ON invoicing_own_document_files BEGIN SELECT RAISE(ABORT, 'An own document file is immutable.'); END");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoicing_own_document_files') && DB::table('invoicing_own_document_files')->exists()) {
            throw new RuntimeException('The invoicing_own_document_files table holds the digests of issued legal documents and is not dropped.');
        }

        Schema::dropIfExists('invoicing_own_document_files');
    }
};
