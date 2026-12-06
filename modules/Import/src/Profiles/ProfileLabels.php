<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final class ProfileLabels
{
    private const array KEYS = [
        'import::profiles.jutasoft_stock_list.name',
        'import::profiles.jutasoft_stock_list.description',
        'import::profiles.axelpro_product_export.name',
        'import::profiles.axelpro_product_export.description',
        'import::profiles.options.skip_placeholder_rows.label',
        'import::profiles.options.skip_placeholder_rows.help',
        'import::profiles.options.skip_placeholder_rows.on',
        'import::profiles.options.skip_placeholder_rows.off',
    ];

    public static function has(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    /**
     * @return list<string>
     */
    public static function required(ImportProfile $profile): array
    {
        $keys = [$profile->nameKey(), $profile->descriptionKey()];

        foreach ($profile->options as $option) {
            $keys[] = $option->labelKey;

            if ($option->helpKey !== null) {
                $keys[] = $option->helpKey;
            }

            array_push($keys, ...array_values($option->valueLabelKeys));
        }

        return $keys;
    }
}
