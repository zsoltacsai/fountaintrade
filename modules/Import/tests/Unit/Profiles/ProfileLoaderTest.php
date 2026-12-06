<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit\Profiles;

use FountainTrade\Import\Profiles\InvalidProfile;
use FountainTrade\Import\Profiles\ProfileLabels;
use FountainTrade\Import\Profiles\ProfileLoader;
use FountainTrade\Import\Profiles\ProfileRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

final class ProfileLoaderTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function valid(): array
    {
        return [
            'key' => 'sample_profile',
            'program' => 'sample',
            'version' => 1,
            'formats' => ['csv'],
            'columns' => [
                'code' => ['headers' => ['Code'], 'required' => true],
                'name' => ['headers' => ['Name']],
            ],
            'targets' => ['products' => ['columns' => ['sku' => 'code', 'name' => 'name']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function load(array $overrides = []): void
    {
        (new ProfileLoader)->load((string) json_encode([...self::valid(), ...$overrides]), 'test.json');
    }

    public function test_the_bundled_profiles_are_valid_and_versioned(): void
    {
        $profiles = (new ProfileRepository(new ProfileLoader))->all();

        $this->assertSame(['axelpro_product_export', 'jutasoft_stock_list'], array_keys($profiles));

        foreach ($profiles as $profile) {
            $this->assertGreaterThanOrEqual(1, $profile->version);
            $this->assertArrayHasKey('products', $profile->targets);
            $this->assertArrayHasKey('stock', $profile->targets);

            foreach (ProfileLabels::required($profile) as $labelKey) {
                $this->assertTrue(ProfileLabels::has($labelKey), $labelKey);
            }
        }
    }

    public function test_a_minimal_profile_loads(): void
    {
        $this->load();
        $this->expectNotToPerformAssertions();
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown top level key' => [['surprise' => true]];
        yield 'unknown format' => [['formats' => ['pdf']]];
        yield 'no required column' => [['columns' => ['code' => ['headers' => ['Code']]]]];
        yield 'empty headers' => [['columns' => ['code' => ['headers' => [], 'required' => true]]]];
        yield 'target maps an unknown column' => [['targets' => ['products' => ['columns' => ['sku' => 'nope']]]]];
        yield 'one column feeds two fields' => [['targets' => ['products' => ['columns' => ['sku' => 'code', 'name' => 'code']]]]];
        yield 'no targets' => [['targets' => []]];
        yield 'zero version' => [['version' => 0]];
        yield 'unknown operator' => [['row_rules' => [['reason' => 'x', 'when' => [['column' => 'code', 'op' => 'sorta']]]]]];
        yield 'invalid pattern' => [['row_rules' => [['reason' => 'x', 'when' => [['column' => 'code', 'op' => 'matches', 'value' => '(']]]]]];
        yield 'condition on unknown column' => [['row_rules' => [['reason' => 'x', 'when' => [['column' => 'nope', 'op' => 'empty']]]]]];
        yield 'rule without conditions' => [['row_rules' => [['reason' => 'x', 'when' => []]]]];
        yield 'fail rule without code' => [['row_rules' => [['reason' => 'x', 'action' => 'fail', 'when' => [['column' => 'code', 'op' => 'empty']]]]]];
        yield 'unknown option reference' => [['row_rules' => [['reason' => 'x', 'option' => ['key' => 'nope', 'value' => 'on'], 'when' => [['column' => 'code', 'op' => 'empty']]]]]];
        yield 'unknown record rule' => [['targets' => ['products' => ['columns' => ['sku' => 'code'], 'record_rules' => [['type' => 'magic']]]]]];
        yield 'record rule on an unmapped field' => [['targets' => ['products' => ['columns' => ['sku' => 'code'], 'record_rules' => [['type' => 'skip_when_zero', 'field' => 'quantity', 'reason' => 'zero']]]]]];
        yield 'duplicate option values' => [['options' => [['key' => 'mode', 'values' => ['on', 'on'], 'default' => 'on']]]];
        yield 'duplicate option keys' => [['options' => [['key' => 'mode', 'values' => ['on', 'off'], 'default' => 'on'], ['key' => 'mode', 'values' => ['on', 'off'], 'default' => 'on']]]];
        yield 'target option value outside the declared values' => [['options' => [['key' => 'mode', 'values' => ['on', 'off'], 'default' => 'on']], 'targets' => ['products' => ['columns' => ['sku' => 'code'], 'options' => ['mode' => 'maybe']]]]];
        yield 'version above the column range' => [['version' => 65536]];
        yield 'leading zero lengths for an unmapped field' => [['targets' => ['products' => ['columns' => ['sku' => 'code'], 'leading_zero_lengths' => ['barcode' => [12]]]]]];
        yield 'derived field that is also mapped' => [['targets' => ['products' => ['columns' => ['sku' => 'code', 'name' => 'name', 'vat_rate' => 'name'], 'record_rules' => [['type' => 'derive_vat_rate', 'field' => 'vat_rate', 'net' => 'sku', 'gross' => 'name', 'rates' => ['27'], 'tolerance' => '1']]]]]];
        yield 'fractional vat rate' => [['targets' => ['products' => ['columns' => ['sku' => 'code', 'name' => 'name'], 'record_rules' => [['type' => 'derive_vat_rate', 'field' => 'vat_rate', 'net' => 'sku', 'gross' => 'name', 'rates' => ['27.5'], 'tolerance' => '1']]]]]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalid')]
    public function test_an_invalid_profile_is_rejected(array $overrides): void
    {
        $this->expectException(InvalidProfile::class);

        $this->load($overrides);
    }

    public function test_the_highest_allowed_version_and_a_target_owned_option_load(): void
    {
        $this->load(['version' => 65535, 'targets' => ['products' => ['columns' => ['sku' => 'code'], 'options' => ['sku_from_barcode' => 'on']]]]);
        $this->expectNotToPerformAssertions();
    }

    public function test_a_broken_profile_file_is_logged_and_skipped_but_fails_the_strict_check(): void
    {
        $directory = sys_get_temp_dir().'/ft-profiles-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/good.json', json_encode(self::valid()));
        file_put_contents($directory.'/broken.json', '{');

        $logger = new class extends AbstractLogger
        {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };

        $repository = new ProfileRepository(new ProfileLoader, $directory, $logger);

        try {
            $this->assertSame(['sample_profile'], array_keys($repository->all()));
            $this->assertSame(['import.profile_invalid'], $logger->messages);
            $this->assertNull($repository->find('broken'));

            $this->expectException(InvalidProfile::class);
            $repository->assertValid();
        } finally {
            array_map(unlink(...), glob($directory.'/*.json') ?: []);
            rmdir($directory);
        }
    }

    public function test_the_bundled_profiles_pass_the_strict_check(): void
    {
        (new ProfileRepository(new ProfileLoader))->assertValid();
        $this->expectNotToPerformAssertions();
    }

    public function test_broken_json_is_rejected(): void
    {
        $this->expectException(InvalidProfile::class);

        (new ProfileLoader)->load('{', 'broken.json');
    }
}
