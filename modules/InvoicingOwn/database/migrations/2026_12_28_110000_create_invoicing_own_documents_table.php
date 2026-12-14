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
        Schema::create('invoicing_own_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('series_id');
            $table->unsignedBigInteger('sequence_number');
            $table->string('document_number', 50);
            $table->string('operation_key', 128);
            $table->string('type', 16);
            $table->string('profile_country_code', 2);
            $table->string('profile_version', 32);
            $table->timestamp('issued_at');
            $table->date('invoice_date');
            $table->date('fulfillment_date')->nullable();
            $table->date('due_date')->nullable();
            $table->char('currency_code', 3);
            $table->integer('net_total');
            $table->integer('tax_total');
            $table->integer('gross_total');
            $table->longText('payload');
            $table->char('payload_sha256', 64);
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'document_number']);
            $table->unique(['tenant_id', 'operation_key']);
            $table->unique(['tenant_id', 'series_id', 'sequence_number'], 'own_documents_series_sequence_unique');
            $table->index(['tenant_id', 'issued_at']);
            $table->foreign(['tenant_id', 'invoice_id'])->references(['tenant_id', 'id'])->on('invoicing_invoices')->restrictOnDelete();
            $table->foreign(['tenant_id', 'series_id'])->references(['tenant_id', 'id'])->on('invoicing_own_series')->restrictOnDelete();
        });

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER invoicing_own_documents_no_update BEFORE UPDATE ON invoicing_own_documents FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An issued own document is immutable.'");
            DB::unprepared("CREATE TRIGGER invoicing_own_documents_no_delete BEFORE DELETE ON invoicing_own_documents FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'An issued own document is immutable.'");
        } elseif ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER invoicing_own_documents_no_update BEFORE UPDATE ON invoicing_own_documents BEGIN SELECT RAISE(ABORT, 'An issued own document is immutable.'); END");
            DB::unprepared("CREATE TRIGGER invoicing_own_documents_no_delete BEFORE DELETE ON invoicing_own_documents BEGIN SELECT RAISE(ABORT, 'An issued own document is immutable.'); END");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoicing_own_documents') && DB::table('invoicing_own_documents')->exists()) {
            throw new RuntimeException('The invoicing_own_documents table holds issued legal documents and is not dropped.');
        }

        Schema::dropIfExists('invoicing_own_documents');
    }
};
