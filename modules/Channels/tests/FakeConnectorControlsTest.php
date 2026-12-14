<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests;

use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\OutboundProduct;
use FountainTrade\Channels\Contracts\OutboundStock;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PushStatus;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Contracts\Testing\StoreScenario;
use FountainTrade\Channels\Tests\Support\FakeConnector;
use Tests\TestCase;

final class FakeConnectorControlsTest extends TestCase
{
    private function access(): ConnectionAccess
    {
        return new ConnectionAccess(new OutboundTarget('https://shop.example', 'shop.example', '93.184.216.34'), ['key' => 'k', 'secret' => 's']);
    }

    public function test_a_rate_limit_carries_the_retry_after_and_counts_the_call(): void
    {
        $fake = new FakeConnector((new StoreScenario)->withFailure(ConnectorFailureReason::RateLimited, 60));

        try {
            $fake->pushStock($this->access(), [new OutboundStock('1', '1')]);
            $this->fail('Expected a rate limit.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(60, $failure->retryAfterSeconds);
        }

        $this->assertSame(1, $fake->calls('pushStock'));
        $this->assertSame(0, $fake->calls('pushPrices'));
    }

    public function test_a_server_error_and_a_timeout_are_reported_as_such(): void
    {
        foreach ([ConnectorFailureReason::Unavailable, ConnectorFailureReason::Timeout] as $reason) {
            try {
                (new FakeConnector((new StoreScenario)->withFailure($reason)))->verify($this->access());
                $this->fail('Expected '.$reason->value);
            } catch (ConnectorFailure $failure) {
                $this->assertSame($reason, $failure->reason);
                $this->assertNull($failure->retryAfterSeconds);
            }
        }
    }

    public function test_a_partial_batch_reports_each_outcome(): void
    {
        $fake = new FakeConnector(new StoreScenario(
            products: [new RemoteProduct('1', null, 'A', 'A', true, '1'), new RemoteProduct('2', null, 'B', 'B', true, '1')],
            rejectedExternalIds: ['2'],
        ));

        $result = $fake->pushStock($this->access(), [new OutboundStock('1', '4'), new OutboundStock('2', '4')]);

        $ok = $result->resultFor('1');
        $rejected = $result->resultFor('2');
        $this->assertNotNull($ok);
        $this->assertNotNull($rejected);
        $this->assertSame(PushStatus::Ok, $ok->status);
        $this->assertSame('rejected_value', $rejected->errorCode);
    }

    public function test_a_vanished_product_is_rejected_as_missing(): void
    {
        $fake = new FakeConnector(new StoreScenario(products: [new RemoteProduct('1', null, 'A', 'A', true, '1')], missingExternalIds: ['1']));

        $this->assertSame('remote_missing', $fake->pushStock($this->access(), [new OutboundStock('1', '4')])->resultFor('1')?->errorCode);
    }

    public function test_an_uncertain_create_leaves_exactly_one_product_and_counts_creations(): void
    {
        $fake = new FakeConnector(new StoreScenario(loseCreateResponse: true));
        $product = new OutboundProduct('key', null, 'SKU', 'Name', null, 100, 'HUF', null);

        try {
            $fake->upsertProducts($this->access(), [$product]);
            $this->fail('Expected a lost response.');
        } catch (ConnectorFailure $failure) {
            $this->assertSame(ConnectorFailureReason::Timeout, $failure->reason);
        }

        $fake->upsertProducts($this->access(), [$product]);

        $this->assertSame(1, $fake->createCalls());
        $this->assertCount(1, $fake->storedProducts());
    }

    public function test_the_fake_connector_is_not_part_of_the_application(): void
    {
        $this->assertNotContains('fake', $this->app->make(ConnectorRegistry::class)->keys());
        $this->assertStringContainsString(DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR, (string) (new \ReflectionClass(FakeConnector::class))->getFileName());
        $this->assertFileDoesNotExist(dirname(__DIR__).'/src/Services/FakeConnector.php');
    }
}
