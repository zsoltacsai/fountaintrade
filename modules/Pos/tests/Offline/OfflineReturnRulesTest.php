<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use FountainTrade\Pos\Http\Requests\StoreOfflineReturnRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class OfflineReturnRulesTest extends TestCase
{
    public function test_a_storno_drops_the_lines_from_the_validated_data_even_with_dotted_or_wildcard_keys(): void
    {
        foreach (['1', 'a.b', '*'] as $key) {
            $validated = $this->validate($this->payload('storno', [$key => ['line_no' => 1, 'quantity' => '1']]));

            $this->assertArrayNotHasKey('lines', $validated, $key);
            $this->assertSame('storno', $validated['type']);
        }
    }

    public function test_a_partial_return_keeps_its_lines_and_requires_them(): void
    {
        $validated = $this->validate($this->payload('partial', ['1' => ['line_no' => 1, 'quantity' => '1']]));

        $this->assertSame([['line_no' => 1, 'quantity' => '1']], array_values($validated['lines']));
        $this->assertTrue(Validator::make($this->payload('partial', []), (new StoreOfflineReturnRequest)->rules())->fails());
    }

    /**
     * @param  array<int|string, array<string, int|string>>  $lines
     * @return array<string, mixed>
     */
    private function payload(string $type, array $lines): array
    {
        return [
            'client_uuid' => '7d444840-9dc0-11d1-b245-5ffdce74fad2',
            'device_sequence' => 2,
            'receipt_number' => 'FT-D01-000002',
            'device_completed_at' => '2026-12-08T12:00:00+00:00',
            'sale_client_uuid' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8',
            'type' => $type,
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validate(array $payload): array
    {
        return Validator::make($payload, (new StoreOfflineReturnRequest)->rules())->validated();
    }
}
