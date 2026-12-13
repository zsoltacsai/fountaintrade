<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Tests\Unit;

use FountainTrade\Channels\Contracts\ChannelConnector;
use FountainTrade\Channels\Contracts\ConnectionAccess;
use FountainTrade\Channels\Contracts\ConnectorCapabilities;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\FieldGroup;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\OutboundTarget;
use FountainTrade\Channels\Contracts\PriceBasis;
use FountainTrade\Channels\Contracts\PushItemResult;
use FountainTrade\Channels\Contracts\PushResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class ContractShapeTest extends TestCase
{
    private const string SECRET = 'ck_canary-0123456789';

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function dataTransferObjects(): iterable
    {
        foreach (glob(dirname(__DIR__, 2).'/src/Contracts/*.php') ?: [] as $file) {
            $class = 'FountainTrade\\Channels\\Contracts\\'.basename($file, '.php');
            \assert(class_exists($class) || interface_exists($class) || enum_exists($class));

            if ((new ReflectionClass($class))->isFinal() && ! enum_exists($class) && ! interface_exists($class) && ! is_a($class, \Throwable::class, true) && $class !== ConnectionAccess::class) {
                yield basename($file, '.php') => [$class];
            }
        }
    }

    /**
     * @param  class-string  $class
     */
    #[DataProvider('dataTransferObjects')]
    public function test_the_data_transfer_objects_are_final_readonly(string $class): void
    {
        $this->assertTrue((new ReflectionClass($class))->isReadOnly(), $class);
    }

    public function test_the_connection_access_cannot_be_serialized_or_exported_with_its_secret(): void
    {
        $access = new ConnectionAccess(new OutboundTarget('https://shop.example', 'shop.example', '93.184.216.34'), ['key' => 'ck_public', 'secret' => self::SECRET]);

        $this->assertSame(self::SECRET, $access->credential('secret'));
        $this->assertSame(['key', 'secret'], $access->credentialNames());

        try {
            serialize($access);
            $this->fail('A connection access must not serialize.');
        } catch (InvalidChannelOperation $error) {
            $this->assertSame('not_serializable', $error->reason);
            $this->assertStringNotContainsString(self::SECRET, $error->getMessage());
        }

        $this->assertStringNotContainsString(self::SECRET, var_export($access, true));
        $this->assertStringNotContainsString(self::SECRET, print_r($access, true));
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($access));
    }

    public function test_a_missing_credential_error_does_not_leak_values(): void
    {
        $access = new ConnectionAccess(new OutboundTarget('https://shop.example', 'shop.example', '93.184.216.34'), ['secret' => self::SECRET]);

        try {
            $access->credential('token');
            $this->fail('Expected a missing credential error.');
        } catch (InvalidChannelOperation $error) {
            $this->assertSame('missing_credential', $error->reason);
            $this->assertStringNotContainsString(self::SECRET, $error->getMessage());
            $this->assertStringNotContainsString(self::SECRET, $error->getTraceAsString());
        }
    }

    public function test_the_credential_parameters_are_marked_sensitive(): void
    {
        $constructor = new ReflectionMethod(ConnectionAccess::class, '__construct');
        $this->assertNotEmpty($constructor->getParameters()[1]->getAttributes(\SensitiveParameter::class));

        $register = new ReflectionMethod(ChannelConnector::class, 'registerWebhooks');
        $this->assertNotEmpty($register->getParameters()[2]->getAttributes(\SensitiveParameter::class));

        $verify = new ReflectionMethod(ChannelConnector::class, 'verifyWebhook');
        $this->assertNotEmpty($verify->getParameters()[2]->getAttributes(\SensitiveParameter::class));
    }

    public function test_the_connector_failure_carries_a_reason_and_no_body(): void
    {
        $failure = ConnectorFailure::of(ConnectorFailureReason::RateLimited, 60);

        $this->assertSame(ConnectorFailureReason::RateLimited, $failure->reason);
        $this->assertSame(60, $failure->retryAfterSeconds);
        $this->assertSame('Channel connector failure: rate_limited', $failure->getMessage());
        $this->assertCount(10, ConnectorFailureReason::cases());
    }

    public function test_a_push_result_answers_per_item(): void
    {
        $result = new PushResult([PushItemResult::ok('a', '7'), PushItemResult::retryable('b', 'timeout'), PushItemResult::rejected('c', 'bad')], 30);

        $this->assertSame('7', $result->resultFor('a')?->externalId);
        $this->assertSame('retryable', $result->resultFor('b')?->status->value);
        $this->assertNull($result->resultFor('missing'));
        $this->assertSame(30, $result->retryAfterSeconds);
    }

    public function test_the_capabilities_are_not_tied_to_one_platform(): void
    {
        $capabilities = new ConnectorCapabilities(50, [FieldGroup::Stock], false, PriceBasis::Net, false);

        $this->assertTrue($capabilities->supports(FieldGroup::Stock));
        $this->assertFalse($capabilities->supports(FieldGroup::Price));
        $this->assertFalse($capabilities->signatureHasTimestamp);
        $this->assertFalse($capabilities->storesMetadata);
    }
}
