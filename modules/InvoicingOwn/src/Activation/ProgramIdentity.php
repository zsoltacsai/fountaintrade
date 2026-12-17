<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Activation;

use Composer\InstalledVersions;

final readonly class ProgramIdentity
{
    public const string PACKAGE = 'fountaintrade/module-invoicing-own';

    public function __construct(
        public string $name,
        public string $identifier,
        public string $version,
    ) {}

    public static function current(): self
    {
        $version = InstalledVersions::isInstalled(self::PACKAGE) ? InstalledVersions::getPrettyVersion(self::PACKAGE) : null;

        return new self(
            (string) config('invoicing-own.program.name'),
            (string) config('invoicing-own.program.identifier'),
            $version === null || $version === '' ? 'unknown' : $version,
        );
    }
}
