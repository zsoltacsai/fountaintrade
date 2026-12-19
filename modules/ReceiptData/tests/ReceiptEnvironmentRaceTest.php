<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class ReceiptEnvironmentRaceTest extends TestCase
{
    use DatabaseTruncation;
    use InteractsWithReceiptDataTenants;
    use SeedsCoreVatReferenceData;

    private int $tenantId;

    private User $owner;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('The race test needs a real MariaDB server.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('The race test needs proc_open.');
        }

        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        $setting = DB::selectOne('SELECT @@innodb_snapshot_isolation AS enabled');
        $this->assertNotNull($setting, 'The innodb_snapshot_isolation variable must exist.');
        $this->assertSame(1, (int) $setting->enabled, 'The race test must run with snapshot isolation enabled.');

        $this->enableFeature('receipt-data.enyugta');
        $this->enableFeature('receipt-data.enyugta-submission');
        $this->seedCoreVatReferenceData();
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->actAsTenant($this->tenantId);
        $locationId = (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(3)),
            'name' => 'Main location',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rate = $this->app->make(VatRateResolver::class)->resolve('HU', 'standard', BudapestCalendarDay::of(now()));
        $this->assertTrue($this->app->make(NavVatCategoryMappings::class)->save($this->tenantId, $rate, 'A', CarbonImmutable::parse('2020-01-01', 'Europe/Budapest'), null));
        $this->app->make(NavTechnicalUserSettingsDirectory::class)->save([
            'login' => 'sandbox-user',
            'tax_number' => '12345678-1-42',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);

        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'location_id' => $locationId,
            'customer_id' => null,
            'payment_method' => 'card',
            'cash_received' => null,
            'note' => null,
            'lines' => [['product_sku' => null, 'description' => 'Manual line', 'quantity' => '1', 'unit_price' => '100', 'vat_rate_code' => 'standard']],
        ])->assertCreated();
        $this->today = CarbonImmutable::now('Europe/Budapest')->toDateString();
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();
        Artisan::call('ft:permissions:sync');
        Artisan::call('ft:plans:seed');

        parent::tearDown();
    }

    public function test_an_open_day_report_built_for_the_sandbox_is_not_saved_when_production_is_enabled_before_the_save(): void
    {
        $result = $this->raceWithEnvironmentSwitch(true);

        $this->assertSame('blocked:environment_changed', $result);
        $this->assertSame(0, DB::table('receipt_data_submissions')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_an_open_day_report_built_for_the_sandbox_is_saved_as_a_sandbox_row_when_nothing_changes(): void
    {
        $result = $this->raceWithEnvironmentSwitch(false);

        $this->assertSame('queued', $result);
        $row = DB::table('receipt_data_submissions')->where('tenant_id', $this->tenantId)->first();
        $this->assertNotNull($row);
        $this->assertSame('sandbox', $row->environment);
        $this->assertSame(1, (int) $row->allow_open_day);
    }

    private function raceWithEnvironmentSwitch(bool $switch): string
    {
        $suffix = bin2hex(random_bytes(4));
        $gate = sys_get_temp_dir().'/receipt-env-gate-'.$suffix;
        $built = sys_get_temp_dir().'/receipt-env-built-'.$suffix;
        $handle = proc_open(
            [PHP_BINARY, __DIR__.'/Support/environment_race_worker.php', (string) $this->tenantId, $gate, $built, $this->today],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['APP_ENV' => 'testing']),
        );
        $this->assertIsResource($handle);
        $this->assertSame("built\n", fgets($pipes[1]));
        $this->assertFileExists($built);

        if ($switch) {
            DB::table('receipt_data_production_approvals')->insert(['tenant_id' => $this->tenantId, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'created_at' => now(), 'updated_at' => now()]);
            $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        }

        touch($gate);
        $output = trim((string) stream_get_contents($pipes[1]));
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($handle), 'The worker failed: '.$error);
        @unlink($gate);
        @unlink($built);
        $this->assertStringNotContainsString('error:', $output, 'The worker raised an exception: '.$error);

        return $output;
    }
}
