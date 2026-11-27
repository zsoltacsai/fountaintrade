<?php

declare(strict_types=1);

namespace Tests\Feature\Storage;

use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('s3')]
class S3DiskIntegrationTest extends TestCase
{
    private AwsS3V3Adapter $disk;

    private string $prefix;

    private string $bucketUrl;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var array<string, mixed> $config */
        $config = config('filesystems.disks.s3');

        $disk = Storage::build([...$config, 'throw' => true]);
        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);
        $this->disk = $disk;

        $this->ensureBucketExists($disk->getClient(), (string) $config['bucket']);

        $this->bucketUrl = rtrim((string) $config['endpoint'], '/').'/'.$config['bucket'].'/';

        $this->prefix = 'integration/'.Str::uuid()->toString();
    }

    protected function tearDown(): void
    {
        $this->disk->deleteDirectory($this->prefix);

        parent::tearDown();
    }

    public function test_it_stores_reads_lists_and_deletes_objects(): void
    {
        $first = "{$this->prefix}/first.txt";
        $second = "{$this->prefix}/nested/second.txt";

        $this->assertTrue($this->disk->put($first, 'first content'));
        $this->assertTrue($this->disk->put($second, 'second content'));

        $this->assertTrue($this->disk->exists($first));
        $this->assertSame('first content', $this->disk->get($first));
        $this->assertSame(strlen('second content'), $this->disk->size($second));

        $this->assertSame([$first], $this->disk->files($this->prefix));
        $this->assertEqualsCanonicalizing([$first, $second], $this->disk->allFiles($this->prefix));

        $this->assertTrue($this->disk->delete($first));

        $this->assertFalse($this->disk->exists($first));
        $this->assertSame([$second], $this->disk->allFiles($this->prefix));
    }

    public function test_it_builds_path_style_urls(): void
    {
        $path = "{$this->prefix}/public.txt";

        $this->assertSame($this->bucketUrl.$path, $this->disk->url($path));
    }

    public function test_it_serves_objects_through_temporary_urls(): void
    {
        $path = "{$this->prefix}/signed.txt";
        $this->disk->put($path, 'signed content');

        $url = $this->disk->temporaryUrl($path, now()->addMinutes(5));
        $this->assertStringStartsWith($this->bucketUrl.$path.'?', $url);

        $response = Http::get($url);
        $this->assertSame(200, $response->status());
        $this->assertSame('signed content', $response->body());

        $tampered = preg_replace('/X-Amz-Signature=[0-9a-f]+/', 'X-Amz-Signature='.str_repeat('0', 64), $url);
        $this->assertNotSame($url, $tampered);
        $this->assertSame(403, Http::get((string) $tampered)->status());
    }

    private function ensureBucketExists(S3Client $client, string $bucket): void
    {
        if (! $client->doesBucketExistV2($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
            $client->waitUntil('BucketExists', ['Bucket' => $bucket]);
        }
    }
}
