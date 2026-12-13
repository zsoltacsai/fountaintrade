<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Closure;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use SensitiveParameter;

final class ConnectionAccess
{
    private readonly Closure $reveal;

    /**
     * @param  array<string, string>  $credentials
     */
    public function __construct(private readonly OutboundTarget $target, #[SensitiveParameter] array $credentials)
    {
        $this->reveal = static fn (): array => $credentials;
    }

    public function http(Factory $http): PendingRequest
    {
        return $http->baseUrl($this->target->url)->withOptions($this->target->requestOptions());
    }

    public function host(): string
    {
        return $this->target->host;
    }

    public function credential(string $name): string
    {
        $credentials = ($this->reveal)();

        return $credentials[$name] ?? throw InvalidChannelOperation::missingCredential($name);
    }

    /**
     * @return list<string>
     */
    public function credentialNames(): array
    {
        return array_map('strval', array_keys(($this->reveal)()));
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['host' => $this->target->host, 'credentials' => $this->credentialNames()];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw InvalidChannelOperation::notSerializable();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        throw InvalidChannelOperation::notSerializable();
    }
}
