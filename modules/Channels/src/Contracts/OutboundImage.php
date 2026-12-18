<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use Carbon\CarbonImmutable;
use SensitiveParameter;

final readonly class OutboundImage
{
    public function __construct(
        #[SensitiveParameter] public string $url,
        public CarbonImmutable $expiresAt,
        public string $version,
        public string $mimeType = 'image/webp',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'url' => '[redacted]',
            'expiresAt' => $this->expiresAt,
            'version' => $this->version,
            'mimeType' => $this->mimeType,
        ];
    }
}
