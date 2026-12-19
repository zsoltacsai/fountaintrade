<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Support\Collection;

final class PriceVersionDiff
{
    /**
     * @param  Collection<int, Price>  $from
     * @param  Collection<int, Price>  $to
     * @return array{changed: list<array{key: string, currency: string, cycle: string, from: string, to: string}>, added: int, missing: int}
     */
    public function compare(Collection $from, Collection $to): array
    {
        $before = $this->index($from);
        $after = $this->index($to);
        $changed = [];
        $added = 0;

        foreach ($after as $row) {
            $previous = $before[$this->rowKey($row)] ?? null;

            if (! $previous instanceof Price) {
                $added++;

                continue;
            }

            if ($previous->amount_minor !== $row->amount_minor) {
                $changed[] = [
                    'key' => $row->item_type.':'.$row->item_slug,
                    'currency' => $row->currency,
                    'cycle' => $row->cycle,
                    'from' => Money::ofMinor($previous->amount_minor, $row->currency)->majorAmount(),
                    'to' => Money::ofMinor($row->amount_minor, $row->currency)->majorAmount(),
                ];
            }
        }

        return [
            'changed' => $changed,
            'added' => $added,
            'missing' => count(array_diff_key($before, $after)),
        ];
    }

    /**
     * @param  Collection<int, Price>  $rows
     * @return array<string, Price>
     */
    private function index(Collection $rows): array
    {
        $indexed = [];

        foreach ($rows as $row) {
            $indexed[$this->rowKey($row)] = $row;
        }

        return $indexed;
    }

    private function rowKey(Price $row): string
    {
        return implode('|', [$row->item_type, $row->item_slug, $row->currency, $row->cycle]);
    }
}
