<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts\Testing;

use Closure;
use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\RemoteProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

abstract class AbstractChannelReadContract extends TestCase
{
    protected const string SECRET = 'cs_canary-9876543210';

    abstract protected function makeConnector(StoreScenario $scenario): ChannelConnector;

    protected function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example', 'shop.example', '93.184.216.34'), ['key' => 'ck_public', 'secret' => self::SECRET]);
    }

    /**
     * @return iterable<string, array{ConnectorFailureReason}>
     */
    public static function failureReasons(): iterable
    {
        foreach (ConnectorFailureReason::cases() as $reason) {
            yield $reason->value => [$reason];
        }
    }

    /**
     * @return array<string, Closure(ChannelConnector): mixed>
     */
    protected function failureOperations(): array
    {
        return [
            'verify' => fn (ChannelConnector $c) => $c->verify($this->access()),
            'listProducts' => fn (ChannelConnector $c) => $c->listProducts($this->access(), null, 10),
        ];
    }

    /**
     * @return list<string>
     */
    protected function operationsFailingWith(ConnectorFailureReason $reason): array
    {
        return array_keys($this->failureOperations());
    }

    public function test_the_capabilities_are_consistent(): void
    {
        $capabilities = $this->makeConnector(new StoreScenario)->capabilities();

        $this->assertGreaterThan(0, $capabilities->batchSize);
        $this->assertNotEmpty($capabilities->fieldGroups);

        foreach ($capabilities->fieldGroups as $group) {
            $this->assertTrue($capabilities->supports($group));
        }

        if ($capabilities->searchesMetadata) {
            $this->assertTrue($capabilities->storesMetadata);
        }
    }

    public function test_verify_describes_the_store(): void
    {
        $profile = $this->makeConnector(new StoreScenario)->verify($this->access());

        $this->assertNotSame('', $profile->name);
        $this->assertSame(3, strlen($profile->currencyCode));
    }

    #[DataProvider('failureReasons')]
    public function test_every_read_and_write_operation_reports_the_failure_reason(ConnectorFailureReason $reason): void
    {
        $retryAfter = $reason === ConnectorFailureReason::RateLimited ? 60 : null;
        $reported = $this->operationsFailingWith($reason);
        $operations = array_intersect_key($this->failureOperations(), array_flip($reported));
        $this->assertCount(count($reported), $operations);

        foreach ($operations as $name => $call) {
            $this->assertFailsWith($reason, $retryAfter, $name, $call, $this->makeConnector((new StoreScenario)->withFailure($reason, $retryAfter)));
        }
    }

    public function test_listing_products_pages_through_the_whole_catalogue_once(): void
    {
        $connector = $this->makeConnector(new StoreScenario(products: $this->products(5)));
        $seen = [];
        $cursor = null;
        $pages = 0;

        do {
            $page = $connector->listProducts($this->access(), $cursor, 2);
            $this->assertLessThanOrEqual(2, count($page->items));

            foreach ($page->items as $item) {
                $seen[] = $item->externalId;
            }

            $cursor = $page->nextCursor;
            $pages++;
        } while ($cursor !== null && $pages < 10);

        $this->assertSame(3, $pages);
        $this->assertSame(['1', '2', '3', '4', '5'], $seen);
    }

    public function test_an_empty_store_lists_nothing(): void
    {
        $page = $this->makeConnector(new StoreScenario)->listProducts($this->access(), null, 10);

        $this->assertSame([], $page->items);
        $this->assertNull($page->nextCursor);
    }

    /**
     * @return list<RemoteProduct>
     */
    protected function products(int $count): array
    {
        $products = [];

        for ($i = 1; $i <= $count; $i++) {
            $products[] = new RemoteProduct((string) $i, null, 'SKU-'.$i, 'Product '.$i, true, '10', 1000 * $i);
        }

        return $products;
    }

    /**
     * @param  Closure(ChannelConnector): mixed  $call
     */
    protected function assertFailsWith(ConnectorFailureReason $reason, ?int $retryAfter, string $operation, Closure $call, ChannelConnector $connector): void
    {
        try {
            $call($connector);
        } catch (ConnectorFailure $failure) {
            $this->assertSame($reason, $failure->reason, $operation);
            $this->assertSame($retryAfter, $failure->retryAfterSeconds, $operation);
            $this->assertNoSecret($failure, $operation);

            return;
        }

        $this->fail($operation.' must fail with '.$reason->value);
    }

    protected function assertNoSecret(\Throwable $failure, string $context): void
    {
        $forms = [$failure->getMessage(), $failure->getTraceAsString(), (string) $failure, (string) json_encode($failure->getMessage())];

        for ($previous = $failure->getPrevious(); $previous !== null; $previous = $previous->getPrevious()) {
            $forms[] = (string) $previous;
        }

        foreach ($forms as $form) {
            $this->assertStringNotContainsString(self::SECRET, $form, $context);
            $this->assertStringNotContainsString('ck_public', $form, $context);
        }
    }
}
