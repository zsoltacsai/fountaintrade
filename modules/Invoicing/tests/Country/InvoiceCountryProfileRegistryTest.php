<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Country;

use FountainTrade\Invoicing\Contracts\Country\CountryAssurance;
use FountainTrade\Invoicing\Contracts\Country\DuplicateCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Invoices\TaggedInvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Tests\Fakes\FakeCountryProfile;
use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;

final class InvoiceCountryProfileRegistryTest extends TestCase
{
    public function test_an_unknown_country_has_no_profile_and_an_empty_registry_lists_nothing(): void
    {
        $registry = $this->registry([]);

        $this->assertNull($registry->find('HU'));
        $this->assertSame([], $registry->all());
    }

    public function test_registered_profiles_are_found_case_insensitively_and_listed_in_country_order(): void
    {
        $hu = new FakeCountryProfile('HU', CountryAssurance::TaxAuthorityReporting);
        $us = new FakeCountryProfile('US');
        $registry = $this->registry([$us, $hu]);

        $this->assertSame($hu, $registry->find('hu'));
        $this->assertSame($us, $registry->find('US'));
        $this->assertNull($registry->find('DE'));
        $this->assertSame([$hu, $us], $registry->all());
    }

    public function test_registering_two_profiles_for_one_country_is_an_error(): void
    {
        $registry = $this->registry([new FakeCountryProfile('HU'), new FakeCountryProfile('HU')]);

        $this->expectException(DuplicateCountryProfile::class);

        $registry->all();
    }

    public function test_a_profile_with_an_invalid_country_code_is_an_error(): void
    {
        $registry = $this->registry([new FakeCountryProfile('hun')]);

        $this->expectException(DuplicateCountryProfile::class);

        $registry->find('HU');
    }

    /**
     * @param  list<InvoiceCountryProfile>  $profiles
     */
    private function registry(array $profiles): TaggedInvoiceCountryProfileRegistry
    {
        $container = new Container;
        $keys = [];

        foreach ($profiles as $index => $profile) {
            $container->instance('profile.'.$index, $profile);
            $keys[] = 'profile.'.$index;
        }

        if ($keys !== []) {
            $container->tag($keys, InvoiceCountryProfile::TAG);
        }

        return new TaggedInvoiceCountryProfileRegistry($container);
    }
}
