<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use RuntimeException;

final class InvalidChannelOperation extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function unknownConnector(string $key): self
    {
        return new self('unknown_connector', sprintf('No channel connector is registered under "%s".', $key));
    }

    public static function connectorAlreadyRegistered(string $key): self
    {
        return new self('connector_already_registered', sprintf('A channel connector is already registered under "%s".', $key));
    }

    public static function invalidConnectorKey(string $key): self
    {
        return new self('invalid_connector_key', sprintf('"%s" is not a valid channel connector key.', $key));
    }

    public static function connectorKeyMismatch(string $key, string $reported): self
    {
        return new self('connector_key_mismatch', sprintf('The connector registered under "%s" reports the key "%s".', $key, $reported));
    }

    public static function missingCredential(string $name): self
    {
        return new self('missing_credential', sprintf('The connection access carries no "%s" credential.', $name));
    }

    public static function notSerializable(): self
    {
        return new self('not_serializable', 'A connection access cannot be serialized.');
    }

    public static function because(string $reason): self
    {
        return new self($reason, $reason);
    }
}
