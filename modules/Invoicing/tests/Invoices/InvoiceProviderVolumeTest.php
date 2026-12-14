<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceProviderVolume;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceProviderVolumeTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_it_counts_only_issued_normal_invoices_of_the_provider_in_the_period_for_the_current_tenant(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        [$otherTenantId, $otherOwner] = $this->tenantWithMember();
        $ids = [];

        foreach ([[$tenantId, $owner], [$otherTenantId, $otherOwner]] as [$tenant, $user]) {
            $this->actAsTenant($tenant);

            for ($index = 0; $index < 7; $index++) {
                $ids[$tenant][] = (int) $this->actingAs($user)->postJson(route('invoicing.store'), $this->invoicePayload())->assertCreated()->json('invoice.id');
            }
        }

        $this->mark($ids[$tenantId][0], 'own', 'issued', 'normal', '2026-12-10 10:00:00');
        $this->mark($ids[$tenantId][1], 'own', 'uncertain', 'normal', '2026-12-31 23:59:59');
        $this->mark($ids[$tenantId][2], 'own', 'issued', 'normal', '2026-11-30 23:59:59');
        $this->mark($ids[$tenantId][3], 'own', 'issued', 'normal', '2027-01-01 00:00:00');
        $this->mark($ids[$tenantId][4], 'billingo', 'issued', 'normal', '2026-12-10 10:00:00');
        $this->mark($ids[$tenantId][5], 'own', 'issued', 'storno', '2026-12-10 10:00:00');
        $this->mark($ids[$tenantId][6], 'own', 'draft', 'normal', '2026-12-10 10:00:00');
        $this->mark($ids[$otherTenantId][0], 'own', 'issued', 'normal', '2026-12-10 10:00:00');

        $this->actAsTenant($tenantId);
        $volume = $this->app->make(InvoiceProviderVolume::class);

        $this->assertSame(2, $volume->issuedCount('own', CarbonImmutable::parse('2026-12-01 00:00:00'), CarbonImmutable::parse('2027-01-01 00:00:00')));
        $this->assertSame(1, $volume->issuedCount('billingo', CarbonImmutable::parse('2026-12-01 00:00:00'), CarbonImmutable::parse('2027-01-01 00:00:00')));
    }

    private function mark(int $invoiceId, string $provider, string $status, string $type, string $attemptedAt): void
    {
        DB::table('invoicing_invoices')->where('id', $invoiceId)->update([
            'provider_code' => $provider,
            'status' => $status,
            'invoice_type' => $type,
            'issue_attempted_at' => $attemptedAt,
        ]);
    }
}
