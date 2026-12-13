<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\VatTreatmentCatalog;
use FountainTrade\Invoicing\Contracts\Country\VatTreatmentEntry;
use FountainTrade\Invoicing\Tests\Fakes\FakeCountryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class ResolverVatTreatmentCatalogTest extends TestCase
{
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    private CarbonImmutable $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCoreVatReferenceData();
        $this->date = CarbonImmutable::parse('2026-12-13');
        $this->app->instance('fake.profile.hu', new FakeCountryProfile('HU', CountryAssurance::TaxAuthorityReporting, ['standard', 'reduced_1', 'reduced_2', 'aam']));
        $this->app->tag(['fake.profile.hu'], InvoiceCountryProfile::TAG);
    }

    public function test_a_country_with_a_profile_exposes_only_the_codes_of_its_first_scope(): void
    {
        $entries = $this->catalog()->entriesFor('HU', $this->date);

        $this->assertEqualsCanonicalizing(
            [['standard', 2700], ['reduced_1', 1800], ['reduced_2', 500], ['aam', 0]],
            array_map(static fn (VatTreatmentEntry $entry): array => [$entry->code, $entry->rateBasisPoints], $entries),
        );

        $aam = array_values(array_filter($entries, static fn (VatTreatmentEntry $entry): bool => $entry->code === 'aam'));
        $this->assertSame(VatTreatment::SubjectExempt, $aam[0]->treatment);
    }

    public function test_a_country_without_a_profile_exposes_no_code_and_rejects_every_code(): void
    {
        $catalog = $this->catalog();

        $this->assertSame([], $catalog->entriesFor('DE', $this->date));
        $this->assertSame('no_country_profile', $catalog->violationFor('DE', 1900, 'standard', $this->date));
        $this->assertSame('no_country_profile', $catalog->violationFor('DE', 1900, null, $this->date));
    }

    public function test_the_external_provider_adapters_do_not_use_the_catalog(): void
    {
        foreach (['InvoicingBillingo', 'InvoicingSzamlazz'] as $module) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3).'/'.$module.'/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
                $this->assertStringNotContainsString('VatTreatmentCatalog', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    public function test_the_violation_codes_follow_the_catalog(): void
    {
        $catalog = $this->catalog();

        $this->assertNull($catalog->violationFor('HU', 2700, 'standard', $this->date));
        $this->assertNull($catalog->violationFor('hu', 0, 'aam', $this->date));
        $this->assertSame('vat_code_required', $catalog->violationFor('HU', 2700, null, $this->date));
        $this->assertSame('vat_rate_mismatch', $catalog->violationFor('HU', 2700, 'reduced_2', $this->date));
        $this->assertSame('unknown_vat_code', $catalog->violationFor('HU', 0, 'tam', $this->date));
        $this->assertSame('unknown_vat_code', $catalog->violationFor('HU', 2700, 'nonexistent', $this->date));
    }

    private function catalog(): VatTreatmentCatalog
    {
        return $this->app->make(VatTreatmentCatalog::class);
    }
}
