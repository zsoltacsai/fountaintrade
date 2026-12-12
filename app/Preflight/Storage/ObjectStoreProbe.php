<?php

declare(strict_types=1);

namespace App\Preflight\Storage;

use Aws\Exception\AwsException;
use Aws\S3\S3ClientInterface;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Throwable;

final readonly class ObjectStoreProbe implements AppFilesProbe
{
    private const int PAYLOAD_BYTES = 2048;

    private const int HTTP_TIMEOUT_SECONDS = 5;

    public function __construct(
        private FilesystemManager $filesystems,
        private Factory $http,
        private Repository $config,
    ) {}

    public function run(string $disk): ProbeOutcome
    {
        /** @var array<string, mixed>|null $config */
        $config = $this->config->get("filesystems.disks.{$disk}");

        if (! is_array($config)) {
            return new ProbeOutcome('the disk is not configured', Exposure::NotApplicable);
        }

        $adapter = $this->filesystems->build([...$config, 'throw' => true]);

        if (! $adapter instanceof FilesystemAdapter) {
            return new ProbeOutcome('the disk cannot be used', Exposure::NotApplicable);
        }

        $path = 'preflight/'.bin2hex(random_bytes(8));
        $payload = random_bytes(self::PAYLOAD_BYTES);
        $exposure = Exposure::NotApplicable;
        $failure = null;

        try {
            $adapter->put($path, $payload);

            if (hash('sha256', (string) $adapter->get($path)) !== hash('sha256', $payload)) {
                $failure = 'the object read back differs from the object written';
            }

            if ($adapter instanceof AwsS3V3Adapter) {
                $exposure = $this->exposure($adapter->getClient(), (string) ($config['bucket'] ?? ''), $path);
            }
        } catch (Throwable $exception) {
            $failure = $this->describe($exception);
        }

        $cleanup = $this->remove($adapter, $path);
        $failure ??= $cleanup;

        return new ProbeOutcome($failure, $exposure);
    }

    private function remove(FilesystemAdapter $adapter, string $path): ?string
    {
        try {
            $adapter->delete($path);

            return $adapter->exists($path) ? 'the probe object could not be deleted' : null;
        } catch (Throwable $exception) {
            return $this->describe($exception);
        }
    }

    private function exposure(S3ClientInterface $client, string $bucket, string $path): Exposure
    {
        $objectUrl = $client->getObjectUrl($bucket, $path);
        $urls = [$objectUrl, substr($objectUrl, 0, -strlen($path))];
        $exposure = Exposure::Private;

        foreach ($urls as $url) {
            try {
                $response = $this->http->timeout(self::HTTP_TIMEOUT_SECONDS)->get($url);
            } catch (ConnectionException) {
                return Exposure::Unknown;
            }

            if ($response->successful()) {
                return Exposure::Public;
            }

            if ($response->serverError()) {
                $exposure = Exposure::Unknown;
            }
        }

        return $exposure;
    }

    private function describe(Throwable $exception): string
    {
        $code = $exception instanceof AwsException ? $exception->getAwsErrorCode() : null;
        $previous = $exception->getPrevious();

        if ($code === null && $previous instanceof AwsException) {
            $code = $previous->getAwsErrorCode();
        }

        return $exception::class.($code === null ? '' : " ({$code})");
    }
}
