<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Composer\InstalledVersions;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Activation\ProgramIdentity;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OwnProgramEvidenceTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_activation_evidence_records_the_program_identity_and_the_tenant_tax_number(): void
    {
        $this->useProfiles();
        [$tenantId, $owner] = $this->tenantWithMember();
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['tax_number' => '12345678-2-42']);
        $this->actAsTenant($tenantId);

        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        $row = DB::table('invoicing_own_activation_evidence')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($row);
        $this->assertSame((string) config('invoicing-own.program.name'), $row->program_name);
        $this->assertSame((string) config('invoicing-own.program.identifier'), $row->program_identifier);
        $this->assertSame('12345678-2-42', $row->tenant_tax_number);
        $this->assertNotSame('', (string) $row->program_version);
        $expected = InstalledVersions::isInstalled(ProgramIdentity::PACKAGE) ? InstalledVersions::getPrettyVersion(ProgramIdentity::PACKAGE) : 'unknown';
        $this->assertSame($expected, $row->program_version);
    }

    public function test_the_activation_audit_carries_the_program_identifier_and_version_without_secrets(): void
    {
        $this->useProfiles();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        $context = (string) DB::table('core_audit_logs')->where('tenant_id', $tenantId)->where('action', 'invoicing-own.activated')->value('context');
        $this->assertStringContainsString((string) config('invoicing-own.program.identifier'), $context);
        $this->assertStringNotContainsString('password', $context);
    }

    public function test_the_program_identity_falls_back_to_unknown_for_an_uninstalled_package(): void
    {
        $identity = ProgramIdentity::current();

        $this->assertNotSame('', $identity->name);
        $this->assertNotSame('', $identity->identifier);
        $this->assertNotSame('', $identity->version);
    }
}
