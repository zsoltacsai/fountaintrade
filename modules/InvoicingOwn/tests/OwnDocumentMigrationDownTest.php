<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class OwnDocumentMigrationDownTest extends TestCase
{
    use DatabaseTruncation;
    use PreparesOwnInvoicer;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
    }

    protected function tearDown(): void
    {
        if (! Schema::hasTable('invoicing_own_documents')) {
            $this->runMigration('up');
        } elseif (! Schema::hasTable('invoicing_own_document_files')) {
            $files = require dirname(__DIR__).'/database/migrations/2026_12_29_110000_create_invoicing_own_document_files_table.php';
            $files->up();
        }

        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_the_down_migration_refuses_to_drop_a_table_that_holds_documents(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->insertRawDocument($tenantId, $this->openSeriesRow()->id, 1);

        try {
            $this->runMigration('down');
            $this->fail('The down migration must not drop issued documents.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('legal documents', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('invoicing_own_documents'));
        $this->assertSame(1, DB::table('invoicing_own_documents')->count());
    }

    public function test_the_down_migration_drops_an_empty_table_and_up_recreates_it_with_its_triggers(): void
    {
        $this->readyTenant();

        $this->runMigration('down');
        $this->assertFalse(Schema::hasTable('invoicing_own_documents'));

        $this->runMigration('up');
        $this->assertTrue(Schema::hasTable('invoicing_own_documents'));
    }

    public function test_the_previous_release_can_recreate_the_empty_documents_table_with_the_files_table_present(): void
    {
        $documents = require dirname(__DIR__).'/database/migrations/2026_12_28_110000_create_invoicing_own_documents_table.php';
        $columns = require dirname(__DIR__).'/database/migrations/2026_12_29_100000_add_render_columns_to_invoicing_own_documents_table.php';

        $documents->down();
        $this->assertFalse(Schema::hasTable('invoicing_own_documents'));
        $this->assertTrue(Schema::hasTable('invoicing_own_document_files'));
        $documents->up();
        $columns->up();
        $this->assertTrue(Schema::hasColumn('invoicing_own_documents', 'renderer'));
        $this->assertFalse(Schema::hasColumn('invoicing_own_documents', 'original_document_id'));

        $correction = require dirname(__DIR__).'/database/migrations/2026_12_30_100000_add_correction_columns_to_invoicing_own_documents_table.php';
        $correction->up();
        $this->assertTrue(Schema::hasColumn('invoicing_own_documents', 'original_document_id'));

        foreach (['2027_01_08_100000_add_wide_money_columns_to_invoicing_own_documents_table.php', '2027_01_08_110000_add_unique_invoice_to_invoicing_own_documents_table.php'] as $file) {
            (require dirname(__DIR__).'/database/migrations/'.$file)->up();
        }

        $this->assertTrue(Schema::hasColumn('invoicing_own_documents', 'gross_minor'));
    }

    public function test_the_correction_columns_down_migration_is_empty_and_keeps_the_chain_data(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->insertRawDocument($tenantId, $this->openSeriesRow()->id, 1);
        $rootId = (int) DB::table('invoicing_own_documents')->value('id');
        DB::table('invoicing_own_documents')->insert([
            ...(array) DB::table('invoicing_own_documents')->where('id', $rootId)->first(),
            'id' => null,
            'invoice_id' => $this->insertInvoiceRow($tenantId, 'down-corrective'),
            'sequence_number' => 2,
            'document_number' => 'RAW-000002',
            'operation_key' => 'down-corrective',
            'type' => 'storno',
            'original_document_id' => $rootId,
            'modification_index' => 1,
        ]);
        $migration = require dirname(__DIR__).'/database/migrations/2026_12_30_100000_add_correction_columns_to_invoicing_own_documents_table.php';

        $migration->down();

        $this->assertTrue(Schema::hasColumn('invoicing_own_documents', 'original_document_id'));
        $this->assertSame($rootId, (int) DB::table('invoicing_own_documents')->where('type', 'storno')->value('original_document_id'));
    }

    private function runMigration(string $direction): void
    {
        $files = [
            '2026_12_28_110000_create_invoicing_own_documents_table.php',
            '2026_12_29_100000_add_render_columns_to_invoicing_own_documents_table.php',
            '2026_12_29_110000_create_invoicing_own_document_files_table.php',
            '2026_12_30_100000_add_correction_columns_to_invoicing_own_documents_table.php',
            '2027_01_08_100000_add_wide_money_columns_to_invoicing_own_documents_table.php',
            '2027_01_08_110000_add_unique_invoice_to_invoicing_own_documents_table.php',
        ];

        foreach ($direction === 'down' ? array_reverse($files) : $files as $file) {
            $migration = require dirname(__DIR__).'/database/migrations/'.$file;
            $this->assertIsObject($migration);
            $this->assertTrue(is_callable([$migration, $direction]));
            call_user_func([$migration, $direction]);
        }
    }
}
