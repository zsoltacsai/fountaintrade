<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Branding;

use FountainTrade\Invoicing\Contracts\InvoiceAppearance;

final readonly class Branding
{
    public function __construct(
        public ?string $footerText,
        public ?string $logoSha256,
        public InvoiceAppearance $defaultAppearance,
    ) {}

    /**
     * @return array{footer: ?string, logo_sha256: ?string}
     */
    public function snapshot(): array
    {
        return ['footer' => $this->footerText, 'logo_sha256' => $this->logoSha256];
    }
}
