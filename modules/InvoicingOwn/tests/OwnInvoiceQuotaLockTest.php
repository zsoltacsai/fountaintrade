<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuotaExceeded;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnInvoiceQuotaLockTest extends TestCase
{
    use DatabaseTruncation;
    use PreparesOwnInvoicer;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('The lock test needs a MariaDB or MySQL server.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::purge('second');
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_a_held_tenant_lock_blocks_the_gate_and_the_first_commit_is_seen_afterwards(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->mock(Entitlements::class, static function ($mock): void {
            $mock->shouldReceive('limit')->with('own_invoices_per_month')->andReturn(1);
        });
        $this->issuedInvoices($tenantId, 2);

        $second = DB::connection('second');
        $second->beginTransaction();
        $second->table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
        $this->setLockWait(DB::connection(), 1);

        /** @var \ArrayObject<int, int> $writes */
        $writes = new \ArrayObject;

        try {
            $this->app->make(OwnInvoiceQuota::class)->admit(InvoiceOperation::Issue, static function () use ($writes): void {
                $writes[] = 1;
            });
            $this->fail('The gate must wait for the tenant row lock.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        }

        $this->assertCount(0, $writes);

        $this->markIssued($second, $tenantId);
        $second->commit();

        $this->expectException(OwnInvoiceQuotaExceeded::class);
        $this->app->make(OwnInvoiceQuota::class)->admit(InvoiceOperation::Issue, static function () use ($writes): void {
            $writes[] = 1;
        });
    }

    public function test_once_the_lock_is_released_the_gate_runs_the_write(): void
    {
        [$tenantId] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->mock(Entitlements::class, static function ($mock): void {
            $mock->shouldReceive('limit')->with('own_invoices_per_month')->andReturn(5);
        });
        $second = DB::connection('second');
        $second->beginTransaction();
        $second->table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
        $second->rollBack();

        /** @var \ArrayObject<int, int> $writes */
        $writes = new \ArrayObject;
        $this->app->make(OwnInvoiceQuota::class)->admit(InvoiceOperation::Issue, static function () use ($writes): void {
            $writes[] = 1;
        });

        $this->assertCount(1, $writes);
    }

    private function setLockWait(Connection $connection, int $seconds): void
    {
        $connection->statement('SET SESSION innodb_lock_wait_timeout = '.$seconds);
    }

    private function issuedInvoices(int $tenantId, int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            $id = DB::table('invoicing_invoices')->insertGetId($this->invoiceRow($tenantId, 'issued'));
            $this->assertGreaterThan(0, $id);
        }
    }

    private function markIssued(Connection $connection, int $tenantId): void
    {
        $connection->table('invoicing_invoices')->insert($this->invoiceRow($tenantId, 'issued'));
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceRow(int $tenantId, string $status): array
    {
        return [
            'tenant_id' => $tenantId,
            'status' => $status,
            'buyer_name' => 'Buyer',
            'buyer_country_code' => 'HU',
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'invoice_type' => 'normal',
            'provider_code' => 'own',
            'issue_attempted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
