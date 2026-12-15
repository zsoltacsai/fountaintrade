<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Customers;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Exceptions\TaxNumberAlreadyUsed;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerWriter;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class CustomerTaxNumberRaceTest extends TestCase
{
    use RefreshDatabase;

    private const string TAX_NUMBER = '12345676-2-42';

    private const string TAX_KEY = '12345676242';

    private int $tenantId = 0;

    private Connection $probe;

    private Connection $main;

    private string $defaultConnection = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The tax number race needs a real MariaDB server.');
        }

        $this->defaultConnection = (string) config('database.default');
        $manager = $this->app->make(DatabaseManager::class);

        foreach (['tax_race_main', 'tax_race_probe'] as $name) {
            config(['database.connections.'.$name => config('database.connections.'.$this->defaultConnection)]);
        }

        $this->main = $manager->connection('tax_race_main');
        $this->probe = $manager->connection('tax_race_probe');

        foreach ([$this->main, $this->probe] as $connection) {
            $connection->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $setting = $connection->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

            $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
            $this->assertSame(1, (int) $setting->enabled, 'The race test must run with snapshot isolation enabled.');
        }

        $this->tenantId = (int) $this->probe->table('tenants')->insertGetId([
            'name' => 'Tax Race Probe',
            'slug' => 'tax-race-probe-'.bin2hex(random_bytes(4)),
            'country_code' => 'HU',
            'currency_code' => 'HUF',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $manager->setDefaultConnection('tax_race_main');
        $this->app->make(ManagesTenantContext::class)->set($this->tenantId);
    }

    protected function tearDown(): void
    {
        if (isset($this->probe) && $this->tenantId !== 0) {
            while ($this->probe->transactionLevel() > 0) {
                $this->probe->rollBack();
            }

            $this->probe->statement('SET FOREIGN_KEY_CHECKS = 0');

            $tables = $this->probe->select("SELECT DISTINCT table_name AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name = 'tenant_id'");

            foreach ($tables as $table) {
                $this->probe->table((string) $table->name)->where('tenant_id', $this->tenantId)->delete();
            }

            $this->probe->table('tenants')->where('id', $this->tenantId)->delete();
            $this->probe->statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $this->app->make(DatabaseManager::class)->setDefaultConnection($this->defaultConnection);

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{name: string, type: CustomerType, tax_number: string, country_code: string}
     */
    private function attributes(array $overrides = []): array
    {
        /** @var array{name: string, type: CustomerType, tax_number: string, country_code: string} $attributes */
        $attributes = array_merge([
            'name' => 'Cég Kft.',
            'type' => CustomerType::DomesticCompany,
            'tax_number' => self::TAX_NUMBER,
            'country_code' => 'HU',
        ], $overrides);

        return $attributes;
    }

    private function rivalWins(string $claim = self::TAX_KEY): void
    {
        $this->probe->table('customers_customers')->insert([
            'tenant_id' => $this->tenantId,
            'name' => 'Rival',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => self::TAX_NUMBER,
            'tax_number_key' => $claim,
            'tax_number_claim' => $claim,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function writer(): CustomerWriter
    {
        return $this->app->make(CustomerWriter::class);
    }

    public function test_a_rival_committing_between_the_check_and_the_insert_is_a_conflict_not_a_server_error(): void
    {
        $fired = false;

        Event::listen('eloquent.creating: '.Customer::class, function () use (&$fired): void {
            if (! $fired) {
                $fired = true;
                $this->rivalWins();
            }
        });

        try {
            $this->writer()->create($this->attributes(), null);
            $this->fail('The writer created a duplicate next to the rival that committed first.');
        } catch (TaxNumberAlreadyUsed) {
            $this->assertTrue($fired);
        }

        $this->assertSame(1, $this->probe->table('customers_customers')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, $this->probe->table('customers_customers')->where('tenant_id', $this->tenantId)->where('name', 'Cég Kft.')->count());
    }

    public function test_a_rival_committing_between_the_check_and_the_update_leaves_the_row_untouched(): void
    {
        $customer = $this->writer()->create($this->attributes(['name' => 'Más Kft.', 'tax_number' => '98765434-1-23']), null);
        $fired = false;

        Event::listen('eloquent.updating: '.Customer::class, function () use (&$fired): void {
            if (! $fired) {
                $fired = true;
                $this->rivalWins();
            }
        });

        try {
            $this->writer()->update($customer, $this->attributes(['name' => 'Más Kft.']), null);
            $this->fail('The writer moved the customer onto a number the rival already holds.');
        } catch (TaxNumberAlreadyUsed) {
            $this->assertTrue($fired);
        }

        $row = $this->probe->table('customers_customers')->where('id', $customer->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('98765434123', $row->tax_number_claim);
        $this->assertSame('98765434123', $row->tax_number_key);
    }

    public function test_an_uncommitted_rival_makes_the_writer_wait_and_the_commit_turns_it_into_a_conflict(): void
    {
        $this->probe->beginTransaction();
        $this->rivalWins();

        try {
            $this->writer()->create($this->attributes(), null);
            $this->fail('The writer did not wait for the uncommitted rival.');
        } catch (DeadlockException|QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
            $this->assertStringNotContainsString('Record has changed', $exception->getMessage());
        }

        $this->probe->commit();

        $this->expectException(TaxNumberAlreadyUsed::class);
        $this->writer()->create($this->attributes(), null);
    }

    public function test_a_rolled_back_rival_leaves_the_number_free(): void
    {
        $this->probe->beginTransaction();
        $this->rivalWins();
        $this->probe->rollBack();

        $customer = $this->writer()->create($this->attributes(), null);

        $this->assertSame(self::TAX_KEY, $customer->tax_number_claim);
    }

    public function test_a_stale_claim_committed_by_a_rival_is_released_under_snapshot_isolation(): void
    {
        $this->probe->table('customers_customers')->insert([
            'tenant_id' => $this->tenantId,
            'name' => 'Elavult',
            'type' => CustomerType::DomesticCompany->value,
            'tax_number' => '98765434-1-23',
            'tax_number_key' => '98765434123',
            'tax_number_claim' => self::TAX_KEY,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customer = $this->writer()->create($this->attributes(), null);

        $this->assertSame(self::TAX_KEY, $customer->refresh()->tax_number_claim);
        $this->assertNull($this->probe->table('customers_customers')->where('name', 'Elavult')->value('tax_number_claim'));
    }
}
