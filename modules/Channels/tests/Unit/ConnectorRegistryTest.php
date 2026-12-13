<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Unit;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Services\InMemoryConnectorRegistry;
use FountainTrade\Channels\Tests\Support\StubConnector;
use PHPUnit\Framework\TestCase;

final class ConnectorRegistryTest extends TestCase
{
    public function test_a_registered_connector_is_found_by_its_key(): void
    {
        $registry = new InMemoryConnectorRegistry;
        $connector = new StubConnector('woocommerce');

        $registry->register('woocommerce', $connector);
        $registry->register('allegro', new StubConnector('allegro'));

        $this->assertSame($connector, $registry->get('woocommerce'));
        $this->assertSame(['allegro', 'woocommerce'], $registry->keys());
    }

    public function test_an_unknown_key_is_a_domain_error(): void
    {
        $this->assertReason('unknown_connector', static fn () => (new InMemoryConnectorRegistry)->get('missing'));
    }

    public function test_registering_the_same_key_twice_fails_and_keeps_the_first(): void
    {
        $registry = new InMemoryConnectorRegistry;
        $first = new StubConnector('woocommerce');
        $registry->register('woocommerce', $first);

        $this->assertReason('connector_already_registered', static fn () => $registry->register('woocommerce', new StubConnector('woocommerce')));
        $this->assertSame($first, $registry->get('woocommerce'));
    }

    public function test_the_key_must_be_well_formed_and_match_the_connector(): void
    {
        $registry = new InMemoryConnectorRegistry;

        $this->assertReason('invalid_connector_key', static fn () => $registry->register('Woo Commerce', new StubConnector('Woo Commerce')));
        $this->assertReason('invalid_connector_key', static fn () => $registry->register('', new StubConnector('')));
        $this->assertReason('connector_key_mismatch', static fn () => $registry->register('woocommerce', new StubConnector('other')));
        $this->assertSame([], $registry->keys());
    }

    /**
     * @param  callable(): mixed  $action
     */
    private function assertReason(string $reason, callable $action): void
    {
        try {
            $action();
        } catch (InvalidChannelOperation $error) {
            $this->assertSame($reason, $error->reason);

            return;
        }

        $this->fail('Expected InvalidChannelOperation: '.$reason);
    }
}
