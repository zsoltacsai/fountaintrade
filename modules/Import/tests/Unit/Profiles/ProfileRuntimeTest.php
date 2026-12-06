<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit\Profiles;

use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Import\Profiles\ProfileLoader;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Profiles\ProfileRuntime;
use FountainTrade\Import\Reading\SourceRow;
use FountainTrade\Import\Services\BuiltRow;
use FountainTrade\Import\Tests\Concerns\BuildsProfileFixtures;
use PHPUnit\Framework\TestCase;

final class ProfileRuntimeTest extends TestCase
{
    use BuildsProfileFixtures;

    /**
     * @param  list<string>  $headers
     * @param  array<string, string>  $options
     */
    private function runtime(string $profile, string $target, array $headers, array $options = []): ProfileRuntime
    {
        $definition = (new ProfileRepository(new ProfileLoader))->find($profile);
        $this->assertNotNull($definition);

        return ProfileRuntime::make($definition, $target, $headers, $options);
    }

    /**
     * @param  list<mixed>  $cells
     */
    private function row(array $cells): SourceRow
    {
        return new SourceRow(array_map(static fn (mixed $cell): string => (string) $cell, $cells));
    }

    /**
     * @param  array<string, scalar|null>  $values
     */
    private function built(array $values, bool $blank = false): BuiltRow
    {
        return new BuiltRow(new ImportRecord(11, $values), [], $blank);
    }

    /**
     * @param  list<ImportIssue>  $issues
     * @return list<string>
     */
    private function codes(array $issues): array
    {
        return array_map(static fn (ImportIssue $issue): string => $issue->code, $issues);
    }

    public function test_the_jutasoft_mapping_follows_the_header_row_not_a_fixed_position(): void
    {
        $runtime = $this->runtime('jutasoft_stock_list', 'products', $this->jutasoftHeader());

        $this->assertSame(
            ['sku' => 10, 'name' => 1, 'barcode' => 0, 'secondary_barcodes' => 21, 'unit' => 16, 'sale_price_gross' => 3, 'purchase_price_net' => 6, 'vat_rate' => 9],
            $runtime->mapping(),
        );

        $reordered = array_reverse($this->jutasoftHeader());
        $mapping = $this->runtime('jutasoft_stock_list', 'products', $reordered)->mapping();

        $this->assertSame(22, $mapping['barcode']);
        $this->assertSame(12, $mapping['sku']);
    }

    public function test_the_stock_target_maps_the_sku_barcode_and_quantity_only(): void
    {
        $mapping = $this->runtime('jutasoft_stock_list', 'stock', $this->jutasoftHeader())->mapping();

        $this->assertSame(['sku' => 10, 'barcode' => 0, 'quantity' => 4], $mapping);
    }

    public function test_summary_rows_are_skipped_and_counted(): void
    {
        $runtime = $this->runtime('jutasoft_stock_list', 'products', $this->jutasoftHeader());

        $this->assertTrue($runtime->skips($this->row(['', 'Eladási érték 27%-os ÁFA', '', '', 1200])));
        $this->assertTrue($runtime->skips($this->row(['', 'eladási érték AJT ÁFA'])));
        $this->assertFalse($runtime->skips($this->row(['5998000000012', 'Eladási érték kávé', '', 100])));
        $this->assertFalse($runtime->skips($this->row(['', 'Kávé', '', 100])));
        $this->assertSame(['summary' => 2], $runtime->skippedCounts());
    }

    public function test_placeholder_rows_need_every_zero_and_the_matching_code(): void
    {
        $runtime = $this->runtime('jutasoft_stock_list', 'products', $this->jutasoftHeader());
        $placeholder = $this->jutasoftRow('12', 'Placeholder', 0, 0, 0, '27%', '12');

        $this->assertTrue($runtime->skips($this->row($placeholder)));
        $this->assertFalse($runtime->skips($this->row($this->jutasoftRow('12', 'Has stock', 0, 3, 0, '27%', '12'))));
        $this->assertFalse($runtime->skips($this->row($this->jutasoftRow('12', 'Has consignment', 0, 0, 0, '27%', '12', 2))));
        $this->assertFalse($runtime->skips($this->row($this->jutasoftRow('12', 'Has price', 100, 0, 0, '27%', '12'))));
        $this->assertFalse($runtime->skips($this->row($this->jutasoftRow('12', 'Other code', 0, 0, 0, '27%', '13'))));
        $this->assertFalse($runtime->skips($this->row($this->jutasoftRow('5998000000012', 'Long barcode', 0, 0, 0, '27%', '5998000000012'))));
        $this->assertSame(['placeholder' => 1], $runtime->skippedCounts());
    }

    public function test_the_placeholder_rule_can_be_switched_off(): void
    {
        $runtime = $this->runtime('jutasoft_stock_list', 'products', $this->jutasoftHeader(), ['skip_placeholder_rows' => 'off']);

        $this->assertFalse($runtime->skips($this->row($this->jutasoftRow('12', 'Placeholder', 0, 0, 0, '27%', '12'))));
        $this->assertSame([], $runtime->skippedCounts());
    }

    public function test_a_short_barcode_is_dropped_with_a_warning_and_a_real_one_is_kept(): void
    {
        $runtime = $this->runtime('axelpro_product_export', 'products', $this->axelHeader());
        $row = $this->row($this->axelRow('Item', '1001', 1, 1, 100, 127, '123'));

        $dropped = $runtime->refine($this->built(['sku' => '1001', 'barcode' => '123']), $row);
        $kept = $runtime->refine($this->built(['sku' => '1001', 'barcode' => '5997412751154']), $row);

        $this->assertNotNull($dropped);
        $this->assertFalse($dropped->record->has('barcode'));
        $this->assertSame(['profile_barcode_ignored'], $this->codes($dropped->issues));
        $this->assertNotNull($kept);
        $this->assertSame('5997412751154', $kept->record->get('barcode'));
        $this->assertSame([], $kept->issues);
    }

    public function test_zero_quantity_rows_are_left_out_of_the_stock_import(): void
    {
        $runtime = $this->runtime('axelpro_product_export', 'stock', $this->axelHeader());
        $row = $this->row($this->axelRow('Item', '1001', 0, 1, 100, 127, '5997412751154'));

        foreach (['0', '0.0', '0,000', '-0'] as $zero) {
            $this->assertNull($runtime->refine($this->built(['sku' => '1001', 'quantity' => $zero]), $row));
        }

        $this->assertNotNull($runtime->refine($this->built(['sku' => '1001', 'quantity' => '-3']), $row));
        $this->assertNotNull($runtime->refine($this->built(['sku' => '1001', 'quantity' => '0.5']), $row));
        $this->assertSame(['zero_quantity' => 4], $runtime->skippedCounts());
    }

    public function test_the_vat_rate_is_derived_only_when_it_is_not_in_the_row(): void
    {
        $runtime = $this->runtime('axelpro_product_export', 'products', $this->axelHeader());
        $row = $this->row($this->axelRow('Item', '1001', 1, 1, 1000, 1270, '5997412751154'));

        $derived = $runtime->refine($this->built(['sku' => '1001', 'sale_price_net' => '1000', 'sale_price_gross' => '1270']), $row);
        $given = $runtime->refine($this->built(['sku' => '1001', 'sale_price_net' => '1000', 'sale_price_gross' => '1270', 'vat_rate' => '5%']), $row);
        $onlyGross = $runtime->refine($this->built(['sku' => '1001', 'sale_price_gross' => '1270']), $row);

        $this->assertSame('27', $derived?->record->get('vat_rate'));
        $this->assertSame('5%', $given?->record->get('vat_rate'));
        $this->assertFalse($onlyGross?->record->has('vat_rate'));
    }

    public function test_a_price_ratio_without_a_matching_rate_is_a_row_error_and_zero_prices_a_warning(): void
    {
        $runtime = $this->runtime('axelpro_product_export', 'products', $this->axelHeader());
        $row = $this->row($this->axelRow('Item', '1001', 1, 1, 1000, 1500, '5997412751154'));

        $mismatch = $runtime->refine($this->built(['sku' => '1001', 'sale_price_net' => '1000', 'sale_price_gross' => '1500']), $row);
        $zero = $runtime->refine($this->built(['sku' => '1001', 'sale_price_net' => '0', 'sale_price_gross' => '0']), $row);

        $this->assertNotNull($mismatch);
        $this->assertTrue($mismatch->hasErrors());
        $this->assertSame(['vat_ratio_mismatch'], $this->codes($mismatch->issues));
        $this->assertSame('sale_price_gross', $mismatch->issues[0]->field);
        $this->assertFalse($mismatch->record->has('vat_rate'));
        $this->assertNotNull($zero);
        $this->assertFalse($zero->hasErrors());
        $this->assertSame(['vat_rate_underivable'], $this->codes($zero->issues));
    }

    public function test_a_foreign_currency_fails_the_row_before_any_derivation(): void
    {
        $runtime = $this->runtime('axelpro_product_export', 'products', $this->axelHeader());
        $euro = $this->row($this->axelRow('Item', '1001', 1, 1, 1000, 1270, '5997412751154', 'db', 'EUR'));
        $forint = $this->row($this->axelRow('Item', '1001', 1, 1, 1000, 1270, '5997412751154', 'db', 'huf'));
        $empty = $this->row($this->axelRow('Item', '1001', 1, 1, 1000, 1270, '5997412751154', 'db', ''));

        $failed = $runtime->refine($this->built(['sku' => '1001', 'sale_price_net' => '1000', 'sale_price_gross' => '1270']), $euro);

        $this->assertNotNull($failed);
        $this->assertTrue($failed->hasErrors());
        $this->assertSame(['unsupported_currency', 'unsupported_currency'], $this->codes($failed->issues));
        $this->assertFalse($failed->record->has('vat_rate'));
        $this->assertFalse($runtime->refine($this->built(['sku' => '1001']), $forint)?->hasErrors());
        $this->assertFalse($runtime->refine($this->built(['sku' => '1001']), $empty)?->hasErrors());
    }

    public function test_the_barcode_warning_range_is_narrower_than_the_generic_one(): void
    {
        $runtime = $this->runtime('axelpro_product_export', 'products', $this->axelHeader());

        $this->assertSame([11, 12], $runtime->leadingZeroLengths('barcode'));
        $this->assertNull($runtime->leadingZeroLengths('sku'));
    }

    public function test_rules_that_need_a_missing_column_stay_inactive(): void
    {
        $headers = array_values(array_filter($this->axelHeader(), static fn (string $header): bool => $header !== 'Eladási ár pénznem'));
        $runtime = $this->runtime('axelpro_product_export', 'products', $headers);
        $row = $this->row(['Item', '1001', 'Group', 1, 'db', 1, 'HUF', 1000, 1270, '5997412751154']);

        $result = $runtime->refine($this->built(['sku' => '1001']), $row);

        $this->assertFalse($result?->hasErrors());
    }
}
