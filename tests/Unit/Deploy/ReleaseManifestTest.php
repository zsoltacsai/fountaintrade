<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use App\Deploy\ContractPolicy;
use App\Deploy\ContractStatus;
use App\Deploy\ReleaseManifest;
use App\Deploy\SemanticVersion;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReleaseManifestTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function comparisons(): iterable
    {
        yield 'patch' => ['2.0.1', '2.0.2', -1];
        yield 'minor over patch' => ['2.1.0', '2.0.9', 1];
        yield 'numeric, not text' => ['2.10.0', '2.9.0', 1];
        yield 'equal' => ['2.0.0', '2.0.0', 0];
        yield 'release over prerelease' => ['2.0.0', '2.0.0-rc.1', 1];
        yield 'prerelease identifiers' => ['2.0.0-rc.2', '2.0.0-rc.10', -1];
        yield 'shorter prerelease first' => ['2.0.0-rc', '2.0.0-rc.1', -1];
    }

    #[DataProvider('comparisons')]
    public function test_versions_are_compared_by_semver(string $left, string $right, int $expected): void
    {
        $this->assertSame($expected, SemanticVersion::parse($left)->compare(SemanticVersion::parse($right)));
    }

    public function test_invalid_versions_are_rejected(): void
    {
        $this->assertFalse(SemanticVersion::isValid('v2.0.0'));
        $this->assertFalse(SemanticVersion::isValid('2.0'));
        $this->assertFalse(SemanticVersion::isValid('02.0.0'));

        $this->expectException(InvalidArgumentException::class);
        SemanticVersion::parse('2.0');
    }

    public function test_releases_are_counted_on_the_release_list_not_on_the_version_numbers(): void
    {
        $manifest = ReleaseManifest::fromList(['2.0.0', '2.0.1', '2.1.0', '3.0.0']);

        $this->assertSame(2, $manifest->releasesBetween(SemanticVersion::parse('2.0.1'), SemanticVersion::parse('3.0.0')));
        $this->assertSame('2.1.0', $manifest->next(SemanticVersion::parse('2.0.1'))?->value);
        $this->assertNull($manifest->releasesBetween(SemanticVersion::parse('2.0.5'), SemanticVersion::parse('3.0.0')));
    }

    public function test_the_list_must_be_increasing(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReleaseManifest::fromList(['2.0.1', '2.0.0']);
    }

    public function test_a_release_is_appended_only_after_the_last_release(): void
    {
        $manifest = ReleaseManifest::fromList(['2.0.0', '2.0.1']);

        $this->assertSame(['2.0.0', '2.0.1', '2.0.2'], $manifest->with(SemanticVersion::parse('2.0.2'))->versions());
        $this->assertSame(['2.0.0', '2.0.1'], $manifest->with(SemanticVersion::parse('2.0.1'))->versions());

        $this->expectException(InvalidArgumentException::class);
        $manifest->with(SemanticVersion::parse('2.0.0-rc.1'));
    }

    public function test_the_shipped_manifest_is_valid(): void
    {
        $this->assertInstanceOf(ReleaseManifest::class, ReleaseManifest::fromFile(dirname(__DIR__, 3).'/release-manifest.json'));
    }

    public function test_the_policy_needs_two_releases_after_unused_since_and_a_later_rollback_target(): void
    {
        $manifest = ReleaseManifest::fromList(['2.0.0', '2.0.1', '2.0.2', '2.0.3']);
        $decide = static fn (string $installed, string $target, string $unusedSince): ContractStatus => (new ContractPolicy($manifest, SemanticVersion::parse($installed), SemanticVersion::parse($target)))
            ->decide('m', '/m.php', SemanticVersion::parse($unusedSince))->status;

        $this->assertSame(ContractStatus::Due, $decide('2.0.3', '2.0.2', '2.0.1'));
        $this->assertSame(ContractStatus::Deferred, $decide('2.0.3', '2.0.2', '2.0.2'));
        $this->assertSame(ContractStatus::Deferred, $decide('2.0.3', '2.0.1', '2.0.1'));
    }

    public function test_the_rollback_floor_is_the_release_after_the_latest_unused_since(): void
    {
        $manifest = ReleaseManifest::fromList(['2.0.0', '2.0.1', '2.0.2', '2.0.3', '2.0.4']);

        $this->assertNull(ContractPolicy::rollbackFloor($manifest, []));
        $this->assertSame('2.0.3', ContractPolicy::rollbackFloor($manifest, [SemanticVersion::parse('2.0.2'), SemanticVersion::parse('2.0.0')])?->value);
    }

    public function test_the_rollback_floor_is_never_guessed(): void
    {
        $manifest = ReleaseManifest::fromList(['2.0.0', '2.0.1']);

        $this->expectException(InvalidArgumentException::class);
        ContractPolicy::rollbackFloor($manifest, [SemanticVersion::parse('2.0.1')]);
    }
}
