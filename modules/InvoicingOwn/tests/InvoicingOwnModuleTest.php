<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Tests\TestCase;

final class InvoicingOwnModuleTest extends TestCase
{
    public function test_the_module_declares_the_provider_capability_and_a_flag_that_is_off_by_default(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/module.json'), true, 16, JSON_THROW_ON_ERROR);

        $this->assertSame('invoicing-own', $manifest['name']);
        $this->assertSame(['invoice-provider'], $manifest['provides']);
        $this->assertSame(['invoicing-own.provider'], array_keys($manifest['features']));
        $this->assertFalse(config('invoicing-own.issuance_enabled'));
        $this->assertSame(3, config('invoicing-own.quota.hard_limit_multiple'));
    }
}
