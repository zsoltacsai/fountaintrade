<?php

declare(strict_types=1);

namespace Tests\Feature\Storage;

use App\Preflight\Storage\Exposure;
use App\Preflight\Storage\ObjectStoreProbe;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('s3')]
final class ObjectStoreProbeS3Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        /** @var array<string, mixed> $config */
        $config = config('filesystems.disks.s3');
        $disk = Storage::build([...$config, 'throw' => true]);
        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);

        $client = $disk->getClient();
        $this->assertInstanceOf(S3Client::class, $client);

        if (! $client->doesBucketExistV2((string) $config['bucket'])) {
            $client->createBucket(['Bucket' => (string) $config['bucket']]);
            $client->waitUntil('BucketExists', ['Bucket' => (string) $config['bucket']]);
        }

        $disk->deleteDirectory('preflight');
    }

    public function test_a_private_bucket_passes_the_roundtrip_and_rejects_anonymous_reads(): void
    {
        $outcome = $this->app->make(ObjectStoreProbe::class)->run('s3');

        $this->assertNull($outcome->failure);
        $this->assertSame(Exposure::Private, $outcome->exposure);
        $this->assertSame([], Storage::build([...config('filesystems.disks.s3'), 'throw' => true])->allFiles('preflight'));
    }

    public function test_an_anonymously_readable_bucket_is_reported_as_public(): void
    {
        Http::fake(['*' => Http::response('<ListBucketResult/>', 200)]);

        $this->assertSame(Exposure::Public, $this->app->make(ObjectStoreProbe::class)->run('s3')->exposure);
    }

    public function test_an_unreachable_anonymous_check_is_reported_as_unknown(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('unreachable')]);

        $this->assertSame(Exposure::Unknown, $this->app->make(ObjectStoreProbe::class)->run('s3')->exposure);
    }
}
