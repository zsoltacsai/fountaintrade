<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Config;

use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use Tests\TestCase;

final class NavSoftwareConfigurationTest extends TestCase
{
    public function test_the_default_software_identifier_has_the_form_the_nav_expects(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9A-Z\-]{18}$/D', (string) config('invoicing.nav.software.id'));
    }

    public function test_the_default_software_identifier_is_the_recognisable_placeholder(): void
    {
        $this->assertTrue(NavSoftwareIdentifier::isPlaceholder(config('invoicing.nav.software.id')));
        $this->assertTrue(NavSoftwareIdentifier::isWellFormed(NavSoftwareIdentifier::PLACEHOLDER));
        $this->assertFalse(NavSoftwareIdentifier::isPlaceholder('VENDOLUM-NAV-00001'));
        $this->assertFalse(NavSoftwareIdentifier::isWellFormed('VENDOLUM-NAV-0001'));
        $this->assertFalse(NavSoftwareIdentifier::isWellFormed(null));
    }

    public function test_the_production_stack_passes_a_registered_form_software_identifier_to_the_application(): void
    {
        $compose = (string) file_get_contents(base_path('compose.prod.yaml'));

        $this->assertSame(1, preg_match('/^\s+NAV_SOFTWARE_ID: "\$\{NAV_SOFTWARE_ID:-([^}"]+)\}"$/m', $compose, $match));

        $identifier = $match[1] ?? '';

        $this->assertSame('VENDOLUM-INV-00001', $identifier);
        $this->assertTrue(NavSoftwareIdentifier::isWellFormed($identifier));
        $this->assertFalse(NavSoftwareIdentifier::isPlaceholder($identifier));
    }

    public function test_the_software_data_carry_the_public_brand_and_a_valid_contact_address(): void
    {
        $software = config('invoicing.nav.software');

        $this->assertSame('Vendolum', $software['name']);
        $this->assertSame('contact@vendolum.com', $software['dev_contact']);
        $this->assertNotFalse(filter_var($software['dev_contact'], FILTER_VALIDATE_EMAIL));
        $this->assertSame('HU', $software['country_code']);
        $this->assertStringNotContainsStringIgnoringCase('fountaintrade', (string) $software['name']);
        $this->assertStringNotContainsStringIgnoringCase('fountaintrade', (string) $software['dev_contact']);
    }

    public function test_every_nav_caller_reads_the_same_software_values(): void
    {
        $shared = ['id', 'name', 'operation', 'main_version', 'dev_name', 'dev_contact'];

        foreach ($shared as $key) {
            $this->assertSame(config("invoicing.nav.software.{$key}"), config("services.nav.software.{$key}"), $key);
        }

        $this->assertNull(config('invoicing-nav-incoming.software'));
    }
}
