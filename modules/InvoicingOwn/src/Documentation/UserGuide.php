<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documentation;

use RuntimeException;

final readonly class UserGuide
{
    public function __construct(private ?string $path = null) {}

    public function path(): string
    {
        return $this->path ?? dirname(__DIR__, 2).'/resources/docs/user-guide.hu.md';
    }

    public function contents(): string
    {
        $contents = file_get_contents($this->path());

        if ($contents === false) {
            throw new RuntimeException('The own invoicer user guide is missing.');
        }

        return $contents;
    }

    public function version(): string
    {
        return $this->header()['version'];
    }

    /**
     * @return list<string>
     */
    public function documentedRoutes(): array
    {
        return $this->header()['features'];
    }

    public function fileName(): string
    {
        return 'vendolum-szamlazo-felhasznaloi-dokumentacio-'.$this->version().'.md';
    }

    /**
     * @return array{version: string, features: list<string>}
     */
    private function header(): array
    {
        $lines = preg_split('/\R/', $this->contents()) ?: [];
        $version = '';
        $features = [];
        $inHeader = false;
        $inFeatures = false;

        foreach ($lines as $line) {
            if (trim($line) === '---') {
                if ($inHeader) {
                    break;
                }

                $inHeader = true;

                continue;
            }

            if (! $inHeader) {
                continue;
            }

            if (str_starts_with($line, 'version:')) {
                $version = trim(substr($line, 8));
                $inFeatures = false;
            } elseif (trim($line) === 'features:') {
                $inFeatures = true;
            } elseif ($inFeatures && preg_match('/^\s*-\s+(\S+)\s*$/', $line, $match) === 1) {
                $features[] = $match[1];
            }
        }

        return ['version' => $version, 'features' => $features];
    }
}
