<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class OutboundTarget
{
    public function __construct(
        public string $url,
        public string $host,
        public string $address,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function requestOptions(int $timeoutSeconds = 15): array
    {
        $resolved = str_contains($this->address, ':') ? '['.$this->address.']' : $this->address;

        return [
            'allow_redirects' => false,
            'verify' => true,
            'timeout' => $timeoutSeconds,
            'curl' => [CURLOPT_RESOLVE => [$this->host.':443:'.$resolved]],
        ];
    }
}
