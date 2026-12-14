<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Branding;

final readonly class ProcessedLogo
{
    public function __construct(
        public string $contents,
        public string $mime,
        public int $width,
        public int $height,
        public string $sha256,
    ) {}
}
