<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Config;

use Tests\TestCase;

final class NavSoftwareConfigurationTest extends TestCase
{
    public function test_the_default_software_identifier_has_the_form_the_nav_expects(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9A-Z\-]{18}$/D', (string) config('invoicing.nav.software.id'));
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
