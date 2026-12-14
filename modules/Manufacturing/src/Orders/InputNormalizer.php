<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Orders;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;

final class InputNormalizer
{
    public static function text(?string $value, int $max): ?string
    {
        $trimmed = $value === null ? null : trim($value);

        return $trimmed === null || $trimmed === '' ? null : mb_substr($trimmed, 0, $max);
    }

    public static function date(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));

        if ($date === false || $date->format('Y-m-d') !== trim($value)) {
            throw InvalidProduction::invalidDueDate();
        }

        return $date->format('Y-m-d');
    }
}
