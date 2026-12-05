<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditRecord;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

final class NavTechnicalUserCredentialsAuditTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    private const array RAW = [
        'login' => 'raw-tech-login',
        'password' => 'raw-tech-password-1',
        'tax_number' => '12345678',
        'signing_key' => 'raw-signing-key-value-xyz',
        'exchange_key' => 'rawexchangekey16',
    ];

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logFile = storage_path('logs/nav-audit-test-'.uniqid().'.log');

        config([
            'logging.channels.single.path' => $this->logFile,
            'logging.channels.stack.channels' => ['single'],
        ]);
    }

    protected function tearDown(): void
    {
        File::delete($this->logFile);

        parent::tearDown();
    }

    public function test_the_first_save_records_every_field_as_set_with_the_actor_and_tenant(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);

        $this->directory()->save(self::RAW);

        $row = (array) DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->first();
        $context = json_decode((string) $row['context'], true, 16, JSON_THROW_ON_ERROR);

        $this->assertSame($tenantId, (int) $row['tenant_id']);
        $this->assertSame($manager->id, (int) $row['actor_id']);
        $this->assertSame('nav_technical_user', $row['subject_type']);
        $this->assertSame(NavTechnicalUserCredentials::FIELDS, array_keys(self::RAW));
        $this->assertSame(NavTechnicalUserCredentials::FIELDS, $context['set']);
        $this->assertSame([], $context['changed']);
        $this->assertSame([], $context['removed']);
        $this->assertAuditAndLogHoldNoRawValue();
    }

    public function test_only_the_modified_field_is_reported_and_an_unchanged_save_records_nothing(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $directory = $this->directory();
        $directory->save(self::RAW);

        $directory->save(self::RAW);
        $this->assertSame(1, $this->auditRowCount());

        $directory->save(['password' => 'rotated-password-9', 'exchange_key' => self::RAW['exchange_key']]);
        $this->assertSame(2, $this->auditRowCount());

        $context = $this->latestContext();
        $this->assertSame([], $context['set']);
        $this->assertSame(['password'], $context['changed']);
        $this->assertSame([], $context['removed']);

        $this->assertAuditAndLogHoldNoRawValue('rotated-password-9');
    }

    public function test_a_key_outside_the_credential_fields_is_never_reported(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);

        $this->directory()->save(['unrelated_extra' => 'unrelated-secret-value']);

        $this->assertSame(0, $this->auditRowCount());
        $this->assertAuditAndLogHoldNoRawValue('unrelated-secret-value');
    }

    public function test_clearing_a_field_is_recorded_as_removed(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);
        $directory = $this->directory();
        $directory->save(self::RAW);

        $directory->save(['signing_key' => '']);

        $context = $this->latestContext();
        $this->assertSame(['signing_key'], $context['removed']);
        $this->assertSame([], $context['set']);
        $this->assertSame([], $context['changed']);
        $this->assertFalse($directory->credentials()?->configured());
        $this->assertAuditAndLogHoldNoRawValue();
    }

    public function test_a_save_without_a_user_is_recorded_without_an_actor(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->directory()->save(self::RAW);

        $row = (array) DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->first();

        $this->assertSame($tenantId, (int) $row['tenant_id']);
        $this->assertNull($row['actor_id']);
    }

    public function test_the_audit_entry_belongs_to_the_saving_tenant_only(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA);
        $this->directory()->save(self::RAW);

        $this->actAsTenant($tenantB);
        $this->actingAs($managerB);
        $this->directory()->save(['login' => 'other-tenant-login']);

        $audit = $this->app->make(AuditLog::class);
        $subjectsFor = static fn (int $tenantId): array => array_map(
            static fn (AuditRecord $record): ?string => $record->actorId === null ? null : (string) $record->actorId,
            array_values(array_filter($audit->recent($tenantId), static fn (AuditRecord $record): bool => $record->action === 'invoicing.nav_credentials.changed')),
        );

        $this->assertSame([(string) $managerA->id], $subjectsFor($tenantA));
        $this->assertSame([(string) $managerB->id], $subjectsFor($tenantB));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->whereNull('tenant_id')->count());
    }

    public function test_a_failing_audit_log_does_not_break_the_save_and_leaks_nothing_into_the_log(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->actingAs($manager);

        $this->app->instance(AuditLog::class, new class(self::RAW) implements AuditLog
        {
            /**
             * @param  array<string, string>  $raw
             */
            public function __construct(private readonly array $raw) {}

            public function record(AuditEntry $entry): void
            {
                throw new RuntimeException(json_encode($entry->context, JSON_THROW_ON_ERROR).implode(',', $this->raw));
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return [];
            }
        });

        $credentials = $this->directory()->save(self::RAW);

        $this->assertTrue($credentials->configured());
        $this->assertStringContainsString('audit.event_failed', File::get($this->logFile));
        $this->assertAuditAndLogHoldNoRawValue();
    }

    private function directory(): NavTechnicalUserSettingsDirectory
    {
        return $this->app->make(NavTechnicalUserSettingsDirectory::class);
    }

    private function auditRowCount(): int
    {
        return DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function latestContext(): array
    {
        $context = DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->orderByDesc('id')->value('context');

        $this->assertIsString($context);

        return json_decode($context, true, 16, JSON_THROW_ON_ERROR);
    }

    private function assertAuditAndLogHoldNoRawValue(string ...$extra): void
    {
        $audit = json_encode(DB::table('core_audit_logs')->get()->all(), JSON_THROW_ON_ERROR);
        $log = File::exists($this->logFile) ? File::get($this->logFile) : '';

        foreach ([...array_values(self::RAW), ...$extra] as $value) {
            $this->assertStringNotContainsString($value, $audit);
            $this->assertStringNotContainsString($value, $log);
        }
    }
}
