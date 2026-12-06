<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit\Profiles;

use FountainTrade\Core\Contracts\Import\ImportChange;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Import\RevertResult;
use FountainTrade\Import\Profiles\ImportProfile;
use FountainTrade\Import\Profiles\ProfileLoader;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ProfileDeclarationTest extends TestCase
{
    /**
     * @param  list<string>  $fields
     * @param  list<ImportOption>  $options
     */
    private function target(array $fields, array $options = []): ImportTarget
    {
        return new class($fields, $options) implements ImportTarget
        {
            /**
             * @param  list<string>  $fields
             * @param  list<ImportOption>  $options
             */
            public function __construct(private readonly array $fields, private readonly array $options) {}

            public function key(): string
            {
                return 'products';
            }

            public function module(): string
            {
                return 'catalog';
            }

            public function requiredPermission(): string
            {
                return 'x';
            }

            public function featureFlag(): string
            {
                return 'x';
            }

            public function fields(): array
            {
                return array_map(static fn (string $key): ImportField => new ImportField($key, $key), $this->fields);
            }

            public function options(): array
            {
                return $this->options;
            }

            public function naturalKeys(): array
            {
                return [];
            }

            public function plan(ImportRecord $record, ImportContext $context): ImportPlan
            {
                throw new LogicException;
            }

            public function apply(ImportRecord $record, ImportContext $context): ImportResult
            {
                throw new LogicException;
            }

            public function revert(ImportChange $change, ImportContext $context): RevertResult
            {
                throw new LogicException;
            }
        };
    }

    /**
     * @param  array<string, mixed>  $target
     */
    private function profile(array $target): ImportProfile
    {
        return (new ProfileLoader)->load((string) json_encode([
            'key' => 'sample_profile',
            'program' => 'sample',
            'version' => 1,
            'formats' => ['csv'],
            'columns' => ['code' => ['headers' => ['Code'], 'required' => true], 'net' => ['headers' => ['Net']], 'gross' => ['headers' => ['Gross']]],
            'targets' => ['products' => $target],
        ]), 'test.json');
    }

    public function test_a_profile_is_declared_by_a_target_that_has_all_its_fields_and_options(): void
    {
        $profile = $this->profile([
            'columns' => ['sku' => 'code', 'sale_price_net' => 'net', 'sale_price_gross' => 'gross'],
            'options' => ['sku_from_barcode' => 'on'],
            'record_rules' => [['type' => 'derive_vat_rate', 'field' => 'vat_rate', 'net' => 'sale_price_net', 'gross' => 'sale_price_gross', 'rates' => ['27'], 'tolerance' => '1']],
        ]);
        $option = new ImportOption('sku_from_barcode', 'x', ['on', 'off'], 'off');

        $this->assertTrue($profile->declaredBy($this->target(['sku', 'sale_price_net', 'sale_price_gross', 'vat_rate'], [$option])));
        $this->assertFalse($profile->declaredBy($this->target(['sku', 'sale_price_net'], [$option])));
        $this->assertFalse($profile->declaredBy($this->target(['sku', 'sale_price_net', 'sale_price_gross'], [$option])));
        $this->assertFalse($profile->declaredBy($this->target(['sku', 'sale_price_net', 'sale_price_gross', 'vat_rate'])));
        $this->assertFalse($profile->declaredBy($this->target(['sku', 'sale_price_net', 'sale_price_gross', 'vat_rate'], [new ImportOption('sku_from_barcode', 'x', ['no', 'yes'], 'no')])));
    }
}
