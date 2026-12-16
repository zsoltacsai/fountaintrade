<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Nav;

use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use FountainTrade\InvoicingHu\Nav\NavSoftware;
use FountainTrade\InvoicingHu\Nav\NavSoftwareInvalid;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NavSoftwareTest extends TestCase
{
    public function test_the_configured_tenant_decided_values_are_usable_in_both_environments(): void
    {
        config(['invoicing.nav.software.id' => 'VENDOLUM-INV-00001']);
        $software = NavSoftware::fromConfig();

        $this->assertSame('Vendolum', $software->name);
        $this->assertSame('contact@vendolum.com', $software->devContact);
        $software->assertUsable(NavEnvironment::Test);
        $software->assertUsable(NavEnvironment::Production);
        $this->addToAssertionCount(1);
    }

    public function test_the_placeholder_is_accepted_for_the_test_environment_only(): void
    {
        config(['invoicing.nav.software.id' => NavSoftwareIdentifier::PLACEHOLDER]);
        $software = NavSoftware::fromConfig();

        $software->assertUsable(NavEnvironment::Test);

        try {
            $software->assertUsable(NavEnvironment::Production);
            $this->fail('The placeholder must be refused for production.');
        } catch (NavSoftwareInvalid $invalid) {
            $this->assertSame(NavSoftwareInvalid::PLACEHOLDER_ID, $invalid->reason);
        }
    }

    #[DataProvider('malformedIdentifiers')]
    public function test_a_malformed_identifier_is_refused_in_both_environments(string $identifier): void
    {
        config(['invoicing.nav.software.id' => $identifier]);
        $software = NavSoftware::fromConfig();

        foreach (NavEnvironment::cases() as $environment) {
            try {
                $software->assertUsable($environment);
                $this->fail('The identifier "'.$identifier.'" must be refused.');
            } catch (NavSoftwareInvalid $invalid) {
                $this->assertSame(NavSoftwareInvalid::MALFORMED_ID, $invalid->reason);
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'seventeen characters' => ['VENDOLUM-INV-0001'];
        yield 'nineteen characters' => ['VENDOLUM-INV-000012'];
        yield 'lowercase' => ['vendolum-inv-00001'];
        yield 'forbidden character' => ['VENDOLUM_INV_00001'];
        yield 'trailing newline' => ["VENDOLUM-INV-00001\n"];
        yield 'space' => ['VENDOLUM INV 00001'];
    }

    #[DataProvider('incompleteData')]
    public function test_incomplete_software_data_is_refused(string $key, string $value): void
    {
        config(['invoicing.nav.software.id' => 'VENDOLUM-INV-00001', 'invoicing.nav.software.'.$key => $value]);

        try {
            NavSoftware::fromConfig()->assertUsable(NavEnvironment::Test);
            $this->fail('Incomplete software data must be refused.');
        } catch (NavSoftwareInvalid $invalid) {
            $this->assertSame(NavSoftwareInvalid::INCOMPLETE, $invalid->reason);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incompleteData(): iterable
    {
        yield 'empty name' => ['name', ''];
        yield 'name over fifty characters' => ['name', str_repeat('a', 51)];
        yield 'unknown operation' => ['operation', 'DESKTOP'];
        yield 'empty version' => ['main_version', ''];
        yield 'version over fifteen characters' => ['main_version', str_repeat('1', 16)];
        yield 'empty developer name' => ['dev_name', ''];
        yield 'contact is not an e-mail address' => ['dev_contact', 'not-an-address'];
    }
}
