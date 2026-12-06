<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

use Psr\Log\LoggerInterface;

final class ProfileRepository
{
    /** @var array<string, ImportProfile>|null */
    private ?array $profiles = null;

    public function __construct(
        private readonly ProfileLoader $loader,
        private readonly ?string $directory = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * @return array<string, ImportProfile>
     */
    public function all(): array
    {
        return $this->profiles ??= $this->read(false);
    }

    public function assertValid(): void
    {
        $this->read(true);
    }

    public function find(string $key): ?ImportProfile
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return list<ImportProfile>
     */
    public function supporting(string $targetKey, string $format): array
    {
        return array_values(array_filter($this->all(), static fn (ImportProfile $profile): bool => $profile->supports($targetKey, $format)));
    }

    /**
     * @return array<string, ImportProfile>
     */
    private function read(bool $strict): array
    {
        $directory = $this->directory ?? dirname(__DIR__, 2).'/profiles';
        $files = glob($directory.'/*.json');
        $profiles = [];

        foreach ($files === false ? [] : $files as $file) {
            try {
                $contents = file_get_contents($file);

                if ($contents === false) {
                    throw new InvalidProfile(basename($file).': the file cannot be read.');
                }

                $profile = $this->loader->load($contents, basename($file));

                if (isset($profiles[$profile->key])) {
                    throw new InvalidProfile(basename($file).': duplicate profile key '.$profile->key.'.');
                }
            } catch (InvalidProfile $exception) {
                if ($strict) {
                    throw $exception;
                }

                $this->logger?->error('import.profile_invalid', ['error' => $exception->getMessage()]);

                continue;
            }

            $profiles[$profile->key] = $profile;
        }

        ksort($profiles);

        return $profiles;
    }
}
