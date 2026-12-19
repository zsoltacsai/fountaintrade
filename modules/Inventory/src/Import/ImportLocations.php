<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Import;

use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Inventory\Models\Location;

final readonly class ImportLocations
{
    public function resolve(string $raw, ImportContext $context, bool $lock, ?Location &$location): ?ImportIssue
    {
        $chosen = $this->chosenId($context);

        if ($raw === '' && $chosen !== null) {
            $location = Location::query()->find($chosen);

            if ($location === null) {
                return new ImportIssue('unknown_location', 'location');
            }
        } elseif ($raw === '') {
            $active = Location::query()->where('active', true)->orderBy('id')->limit(2)->get();

            if ($active->count() !== 1) {
                return new ImportIssue('location_required', 'location');
            }

            $location = $active->first();
        } else {
            $matches = Location::query()->where('code', $raw)->limit(2)->get();

            if ($matches->isEmpty()) {
                $matches = Location::query()->where('name', $raw)->orderBy('id')->limit(2)->get();
            }

            if ($matches->isEmpty()) {
                return new ImportIssue('unknown_location', 'location');
            }

            if ($matches->count() > 1) {
                return new ImportIssue('ambiguous_location', 'location');
            }

            $location = $matches->first();
        }

        if ($lock && $location !== null) {
            $location = Location::query()->whereKey($location->id)->lockForUpdate()->first();

            if ($location === null) {
                return new ImportIssue('unknown_location', 'location');
            }
        }

        if ($location !== null && ! $location->active) {
            return new ImportIssue('location_inactive', 'location');
        }

        return null;
    }

    public function chosenId(ImportContext $context): ?int
    {
        $value = $context->option('default_location', '');

        return ctype_digit($value) && $value !== '0' ? (int) $value : null;
    }

    public function option(): ImportOption
    {
        $labels = ['' => 'inventory::import.options.values.no_default_location'];
        $values = [''];

        foreach (Location::query()->where('active', true)->orderBy('name')->orderBy('id')->limit(100)->get(['id', 'name']) as $location) {
            $values[] = (string) $location->id;
            $labels[(string) $location->id] = $location->name;
        }

        /** @var array<string, string> $labels */
        return new ImportOption(
            'default_location',
            'inventory::import.options.default_location',
            $values,
            '',
            'inventory::import.options.default_location_help',
            $labels,
        );
    }
}
