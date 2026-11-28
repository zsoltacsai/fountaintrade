<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Deploy\ReleaseManifest;
use App\Deploy\SemanticVersion;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ReleaseManifestCommand extends Command
{
    protected $signature = 'ft:release:manifest
        {version : The release version (X.Y.Z, a leading v is ignored)}
        {--check : Only check that the version is listed (exit 1 if not)}';

    protected $description = 'Add a release to release-manifest.json, or check that a release tag is listed in it';

    public function handle(): int
    {
        $value = ltrim((string) $this->argument('version'), 'v');
        $path = (string) config('deploy.release_manifest');

        if (! SemanticVersion::isValid($value)) {
            $this->components->error("Not a semantic version: {$value}");

            return self::INVALID;
        }

        try {
            $manifest = ReleaseManifest::fromFile($path);
            $version = SemanticVersion::parse($value);

            if ($this->option('check') === true) {
                if ($manifest->position($version) === null) {
                    $this->components->error("{$value} is not in the release manifest; run php artisan ft:release:manifest {$value} in the release commit before tagging.");

                    return self::FAILURE;
                }

                $this->components->info("{$value} is in the release manifest.");

                return self::SUCCESS;
            }

            $updated = $manifest->with($version);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        file_put_contents($path, json_encode(['releases' => $updated->versions()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        $this->components->info("{$value} is in the release manifest.");

        return self::SUCCESS;
    }
}
