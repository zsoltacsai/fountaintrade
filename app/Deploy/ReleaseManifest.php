<?php

declare(strict_types=1);

namespace App\Deploy;

use InvalidArgumentException;
use JsonException;

final readonly class ReleaseManifest
{
    /**
     * @param  list<SemanticVersion>  $releases
     */
    private function __construct(private array $releases) {}

    public static function fromFile(string $path): self
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("The release manifest is missing: {$path}");
        }

        try {
            $manifest = json_decode((string) file_get_contents($path), true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException("The release manifest is not valid JSON: {$path}", previous: $exception);
        }

        if (! is_array($manifest) || ! isset($manifest['releases']) || ! is_array($manifest['releases']) || ! array_is_list($manifest['releases'])) {
            throw new InvalidArgumentException("The release manifest needs a 'releases' list: {$path}");
        }

        return self::fromList(array_map(static fn (mixed $release): string => is_string($release) ? $release : '', $manifest['releases']));
    }

    /**
     * @param  list<string>  $releases
     */
    public static function fromList(array $releases): self
    {
        $versions = array_map(SemanticVersion::parse(...), $releases);

        foreach ($versions as $index => $version) {
            if ($index > 0 && $versions[$index - 1]->compare($version) >= 0) {
                throw new InvalidArgumentException("The release manifest must list increasing versions: {$versions[$index - 1]->value} before {$version->value}");
            }
        }

        return new self($versions);
    }

    public function with(SemanticVersion $release): self
    {
        if ($this->position($release) !== null) {
            return $this;
        }

        $last = $this->releases === [] ? null : $this->releases[array_key_last($this->releases)];

        if ($last !== null && $last->compare($release) >= 0) {
            throw new InvalidArgumentException("{$release->value} is not newer than the last release {$last->value}");
        }

        return new self([...$this->releases, $release]);
    }

    /**
     * @return list<string>
     */
    public function versions(): array
    {
        return array_map(static fn (SemanticVersion $release): string => $release->value, $this->releases);
    }

    public function position(SemanticVersion $version): ?int
    {
        foreach ($this->releases as $index => $release) {
            if ($release->equals($version)) {
                return $index;
            }
        }

        return null;
    }

    public function releasesBetween(SemanticVersion $from, SemanticVersion $to): ?int
    {
        $fromPosition = $this->position($from);
        $toPosition = $this->position($to);

        if ($fromPosition === null || $toPosition === null) {
            return null;
        }

        return $toPosition - $fromPosition;
    }

    public function next(SemanticVersion $version): ?SemanticVersion
    {
        $position = $this->position($version);

        return $position === null ? null : ($this->releases[$position + 1] ?? null);
    }
}
