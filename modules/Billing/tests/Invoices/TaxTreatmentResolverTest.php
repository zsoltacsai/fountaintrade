<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Invoices;

use FountainTrade\Billing\Invoices\TaxTreatment;
use FountainTrade\Billing\Invoices\TaxTreatmentResolver;
use Tests\TestCase;

final class TaxTreatmentResolverTest extends TestCase
{
    private function resolver(): TaxTreatmentResolver
    {
        return $this->app->make(TaxTreatmentResolver::class);
    }

    public function test_a_domestic_customer_gets_the_aam_treatment_while_the_platform_is_not_vat_registered(): void
    {
        config(['billing.platform_vat_status' => 'aam']);

        $decision = $this->resolver()->resolve('HU', true, null, null);

        $this->assertSame(TaxTreatment::Aam, $decision->treatment);
        $this->assertSame(0, $decision->rateBasisPoints);
        $this->assertSame(['net' => 3990, 'tax' => 0], $decision->split(3990));
    }

    public function test_a_vat_registered_platform_charges_the_configured_domestic_rate_and_splits_the_gross(): void
    {
        config(['billing.platform_vat_status' => 'vat_registered', 'billing.tax.default_rate_basis_points' => 2700]);

        $decision = $this->resolver()->resolve('hu', false, null, null);

        $this->assertSame(TaxTreatment::Domestic, $decision->treatment);
        $this->assertSame(2700, $decision->rateBasisPoints);
        $this->assertSame(['net' => 3150, 'tax' => 850], $decision->split(4000));
        $this->assertSame(4000, array_sum($decision->split(4000)));
    }

    public function test_an_eu_taxable_customer_with_a_verified_vat_id_gets_reverse_charge_and_others_manual_review(): void
    {
        $reverse = $this->resolver()->resolve('DE', true, 'DE123456789', 'vies-1');
        $unverified = $this->resolver()->resolve('DE', true, 'DE123456789', null);
        $private = $this->resolver()->resolve('DE', false, null, null);

        $this->assertSame(TaxTreatment::ReverseCharge, $reverse->treatment);
        $this->assertSame(0, $reverse->rateBasisPoints);
        $this->assertSame('vies-1', $reverse->viesRef);
        $this->assertSame(TaxTreatment::EuReview, $unverified->treatment);
        $this->assertSame([0, 'eu_vat_id_unverified', null], [$unverified->rateBasisPoints, $unverified->reviewReason, $unverified->viesRef]);
        $this->assertSame([TaxTreatment::EuReview, 0, 'eu_rate_unresolved'], [$private->treatment, $private->rateBasisPoints, $private->reviewReason]);
    }

    public function test_a_foreign_eu_customer_never_gets_the_hungarian_rate_under_either_vat_status(): void
    {
        foreach (['aam', 'vat_registered'] as $status) {
            config(['billing.platform_vat_status' => $status, 'billing.tax.default_rate_basis_points' => 2700]);

            $decision = $this->resolver()->resolve('FR', false, null, null);

            $this->assertSame([TaxTreatment::EuReview, 0, ['net' => 4000, 'tax' => 0]], [$decision->treatment, $decision->rateBasisPoints, $decision->split(4000)]);
        }
    }

    public function test_a_customer_outside_the_eu_is_out_of_scope(): void
    {
        $decision = $this->resolver()->resolve('US', true, 'US-1', null);

        $this->assertSame(TaxTreatment::OutOfScope, $decision->treatment);
        $this->assertSame(0, $decision->rateBasisPoints);
    }
}
