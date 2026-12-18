<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Numbering\OwnNumberFormat;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class OwnSeriesTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_default_pattern_renders_prefix_year_and_a_padded_sequence(): void
    {
        $this->assertSame('FT-2026-000001', OwnNumberFormat::render(OwnNumberFormat::DEFAULT_PATTERN, 'FT', 2026, 1, 6));
        $this->assertSame('FT-000042', OwnNumberFormat::render('{prefix}-{sequence}', 'FT', null, 42, 6));
        $this->assertSame(999999, OwnNumberFormat::largestSequence(6));
    }

    public function test_the_owner_opens_a_series_with_the_default_pattern_and_it_is_audited(): void
    {
        [$owner] = $this->activatedOwner();

        $response = $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])
            ->assertCreated()
            ->assertJsonPath('series.pattern', '{prefix}-{year}-{sequence}')
            ->assertJsonPath('series.next_sequence', 1)
            ->assertJsonPath('series.open', true);

        $this->assertSame(1, OwnSeries::query()->count());
        $this->assertDatabaseHas('core_audit_logs', ['action' => 'invoicing-own.series.opened', 'subject_id' => (string) $response->json('series.id')]);
    }

    public function test_the_pattern_is_series_data_so_another_pattern_needs_no_code_change(): void
    {
        [$owner] = $this->activatedOwner();

        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'ABC', 'pattern' => '{prefix}/{sequence}', 'sequence_width' => 4])
            ->assertUnprocessable();

        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'ABC', 'pattern' => '{prefix}-{sequence}', 'sequence_width' => 4])
            ->assertCreated()
            ->assertJsonPath('series.pattern', '{prefix}-{sequence}')
            ->assertJsonPath('series.sequence_width', 4);
    }

    public function test_only_a_member_with_the_manage_permission_can_open_or_close_a_series(): void
    {
        $this->enableFeature('invoicing-own.provider');
        $this->useProfiles();

        foreach ([SystemRole::Manager, SystemRole::Accountant, SystemRole::Cashier] as $role) {
            [$tenantId, $member] = $this->tenantWithMember($role);
            $this->actAsTenant($tenantId);

            $this->actingAs($member)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])->assertForbidden();
            $this->actingAs($member)->postJson(route('invoicing.own.series.close', 1))->assertForbidden();
        }

        $this->assertSame(0, OwnSeries::withoutTenantScope()->count());
    }

    public function test_invalid_input_is_rejected(): void
    {
        [$owner] = $this->activatedOwner();
        $url = route('invoicing.own.series.store');

        foreach ([
            ['prefix' => 'F T', 'year' => 2026],
            ['prefix' => '', 'year' => 2026],
            ['prefix' => str_repeat('A', 17), 'year' => 2026],
            ['prefix' => 'FT', 'pattern' => '{prefix}-{sequence}-{sequence}'],
            ['prefix' => 'FT', 'pattern' => '{prefix}-{year}-{sequence}'],
            ['prefix' => 'FT', 'pattern' => '{sequence}'],
            ['prefix' => 'FT', 'pattern' => '{prefix}-{sequence}', 'year' => 2026],
            ['prefix' => 'FT', 'pattern' => str_repeat('x', 65)],
            ['prefix' => 'FT', 'year' => 2026, 'sequence_width' => 10],
            ['prefix' => 'FT', 'year' => 2026, 'sequence_width' => 0],
        ] as $payload) {
            $this->actingAs($owner)->postJson($url, $payload)->assertUnprocessable();
        }

        $this->assertSame(0, OwnSeries::query()->count());
    }

    public function test_a_second_open_series_and_a_reused_prefix_are_refused_and_a_closed_series_cannot_be_reopened(): void
    {
        [$owner] = $this->activatedOwner();
        $first = $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])->assertCreated()->json('series.id');

        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'GT', 'year' => 2026])->assertUnprocessable()->assertJsonValidationErrors('prefix');

        $this->actingAs($owner)->postJson(route('invoicing.own.series.close', $first))->assertOk()->assertJsonPath('series.open', false);
        $this->actingAs($owner)->postJson(route('invoicing.own.series.close', $first))->assertUnprocessable();
        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])->assertUnprocessable();
        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'GT', 'year' => 2026])->assertCreated();

        $closed = OwnSeries::query()->findOrFail((int) $first);
        $this->expectException(LogicException::class);
        $closed->forceFill(['closed_at' => null])->save();
    }

    public function test_the_profile_can_reject_a_numbering_that_does_not_fit(): void
    {
        [$owner] = $this->activatedOwner();

        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'ab', 'year' => 2026])
            ->assertUnprocessable()->assertJsonValidationErrors('prefix');
        $this->assertSame(0, OwnSeries::query()->count());
    }

    public function test_a_series_needs_the_activation(): void
    {
        $this->enableFeature('invoicing-own.provider');
        $this->useProfiles();
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])->assertUnprocessable();
        $this->assertSame(0, OwnSeries::query()->count());
    }

    public function test_in_production_a_series_cannot_be_opened_until_the_numbering_confirmation_is_recorded(): void
    {
        $this->useProfiles();
        $this->enableFeature('invoicing-own.provider');
        config([
            'app.env' => 'production',
            'invoicing-own.declarations_version' => '2027-01-10',
            'invoicing-own.approved_declarations_versions' => ['2027-01-10'],
        ]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->assignBusinessPlan($tenantId);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])
            ->assertUnprocessable()->assertJsonValidationErrors('prefix');
        $this->assertSame(0, OwnSeries::query()->count());

        config(['invoicing-own.numbering_confirmed' => true]);
        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])->assertCreated();
    }

    public function test_a_tenant_cannot_see_or_close_another_tenants_series(): void
    {
        [$ownerA] = $this->activatedOwner();
        $seriesA = $this->actingAs($ownerA)->postJson(route('invoicing.own.series.store'), ['prefix' => 'AAA', 'year' => 2026])->assertCreated()->json('series.id');

        [$tenantB, $ownerB] = $this->tenantWithMember();
        $this->actAsTenant($tenantB);
        $this->assignBusinessPlan($tenantB);
        $this->app->make(OwnInvoicerActivation::class)->activate($ownerB, 'password', $this->allDeclarations(), null, null);

        $this->actingAs($ownerB)->postJson(route('invoicing.own.series.close', $seriesA))->assertNotFound();
        $this->assertNull(OwnSeries::query()->find($seriesA));
        $this->assertTrue(OwnSeries::withoutTenantScope()->findOrFail((int) $seriesA)->isOpen());

        $this->actingAs($ownerB)->postJson(route('invoicing.own.series.store'), ['prefix' => 'AAA', 'year' => 2026])->assertCreated();
        $this->assertSame(2, DB::table('invoicing_own_series')->count());
    }

    public function test_the_series_listing_is_part_of_the_settings_payload(): void
    {
        [$owner] = $this->activatedOwner();
        $this->actingAs($owner)->postJson(route('invoicing.own.series.store'), ['prefix' => 'FT', 'year' => 2026])->assertCreated();

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))
            ->assertOk()
            ->assertJsonPath('series.0.prefix', 'FT')
            ->assertJsonPath('numbering_confirmed', true);
    }

    private function assignBusinessPlan(int $tenantId): void
    {
        Artisan::call('ft:plans:seed');
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'business');
    }

    /**
     * @return array{0: User, 1: int}
     */
    private function activatedOwner(): array
    {
        $this->useProfiles();
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->assignBusinessPlan($tenantId);
        $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);

        return [$owner, $tenantId];
    }
}
