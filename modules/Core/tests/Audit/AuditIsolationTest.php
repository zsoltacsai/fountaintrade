<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditRecord;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\CoreNotification;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Notifications\TenantWelcomeNotification;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditIsolationTest extends TestCase
{
    use InteractsWithAuditLog;
    use RefreshDatabase;

    public function test_a_tenant_only_reads_its_own_audit_entries(): void
    {
        $tenantA = Tenant::create(['name' => 'Alpha Store']);
        $tenantB = Tenant::create(['name' => 'Beta Store']);
        $user = User::factory()->create();
        $audit = $this->app->make(AuditLog::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $audit->record(new AuditEntry('tenant.settings.updated', tenantId: $tenantA->id, actorId: $user->id));
        $audit->record(new AuditEntry('tenant.settings.updated', tenantId: $tenantB->id, actorId: $user->id));
        $context->clear();
        $audit->record(new AuditEntry('feature_flag.changed', tenantId: null, actorType: 'system'));

        $forA = $context->runAs($tenantA->id, fn (): array => $audit->recent());
        $forB = $context->runAs($tenantB->id, fn (): array => $audit->recent());

        $this->assertCount(1, $forA);
        $this->assertCount(1, $forB);
        $this->assertSame($tenantA->id, $forA[0]->tenantId);
        $this->assertSame($tenantB->id, $forB[0]->tenantId);

        $context->clear();

        $this->assertSame([], $audit->recent());
    }

    public function test_platform_entries_are_not_returned_to_a_tenant(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $audit = $this->app->make(AuditLog::class);
        $context = $this->app->make(ManagesTenantContext::class);

        $context->clear();
        $audit->record(new AuditEntry('feature_flag.changed', tenantId: null, actorType: 'system', context: ['flag' => 'core.members']));

        $this->assertSame([], $context->runAs($tenant->id, fn (): array => $audit->recent()));
    }

    public function test_audit_records_expose_the_context_and_the_request_metadata(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);
        $user = User::factory()->create();
        $audit = $this->app->make(AuditLog::class);

        $audit->record(new AuditEntry(
            action: 'role.assigned',
            tenantId: $tenant->id,
            actorId: $user->id,
            subjectType: 'user',
            subjectId: $user->id,
            context: ['role' => 'manager'],
        ));

        $records = $this->app->make(ManagesTenantContext::class)->runAs($tenant->id, fn (): array => $audit->recent());

        $this->assertCount(1, $records);
        $this->assertInstanceOf(AuditRecord::class, $records[0]);
        $this->assertSame('role.assigned', $records[0]->action);
        $this->assertSame($user->id, $records[0]->actorId);
        $this->assertSame('manager', $records[0]->context['role']);
    }

    public function test_notifications_are_scoped_to_the_tenant(): void
    {
        $tenantA = Tenant::create(['name' => 'Alpha Store']);
        $tenantB = Tenant::create(['name' => 'Beta Store']);
        $user = User::factory()->create();
        $context = $this->app->make(ManagesTenantContext::class);

        $this->app->make(NotificationCenter::class)->send($user, new TenantWelcomeNotification('Alpha Store'), $tenantA->id);

        $this->assertSame(0, $context->runAs($tenantB->id, fn (): int => CoreNotification::query()->count()));
        $this->assertSame(1, $context->runAs($tenantA->id, fn (): int => CoreNotification::query()->count()));
        $this->assertSame(1, $context->runAs($tenantA->id, fn (): int => $user->notifications()->count()));
        $this->assertSame(0, $context->runAs($tenantB->id, fn (): int => $user->notifications()->count()));
    }

    public function test_the_context_never_contains_secrets(): void
    {
        $tenant = Tenant::create(['name' => 'Alpha Store']);

        $this->app->make(AuditLog::class)->record(new AuditEntry(
            action: 'test.redaction',
            tenantId: $tenant->id,
            context: [
                'name' => 'Visible name',
                'password' => 'super-secret-password',
                'nested' => [
                    'api_key' => 'sk-live-123456',
                    'tax_number' => '12345678-2-42',
                    'iban' => 'HU42117730161111222233334444',
                    'safe' => 'kept',
                ],
            ],
        ));

        $raw = (string) DB::table('core_audit_logs')->where('action', 'test.redaction')->value('context');
        $context = $this->auditContext(['context' => $raw]);

        $this->assertSame('Visible name', $context['name']);
        $this->assertSame('[REDACTED]', $context['password']);
        $this->assertSame('[REDACTED]', $context['nested']['api_key']);
        $this->assertSame('[REDACTED]', $context['nested']['tax_number']);
        $this->assertSame('[REDACTED]', $context['nested']['iban']);
        $this->assertSame('kept', $context['nested']['safe']);
        $this->assertStringNotContainsString('super-secret-password', $raw);
        $this->assertStringNotContainsString('sk-live-123456', $raw);
        $this->assertStringNotContainsString('12345678-2-42', $raw);
    }
}
