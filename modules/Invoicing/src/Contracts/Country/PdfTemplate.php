<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use InvalidArgumentException;

final readonly class PdfTemplate
{
    /**
     * @param  array<string, string>  $labelKeys
     */
    public function __construct(
        public string $identifier,
        public string $version,
        public array $labelKeys,
    ) {
        if (preg_match('/^[a-z][a-z0-9._-]{1,63}$/', $identifier) !== 1 || preg_match('/^[0-9][0-9A-Za-z.+-]{0,31}$/', $version) !== 1) {
            throw new InvalidArgumentException('Invalid PDF template identity.');
        }
    }
}
