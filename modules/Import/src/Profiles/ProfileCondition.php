<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileCondition
{
    public const array OPERATORS = ['empty', 'not_empty', 'matches', 'equals_column', 'zero_or_empty', 'in', 'not_in'];

    /**
     * @param  string|list<string>|null  $value
     */
    public function __construct(
        public string $column,
        public string $operator,
        public string|array|null $value = null,
    ) {}

    public static function delimited(string $pattern): string
    {
        return '/'.str_replace('/', '\/', $pattern).'/iu';
    }
}
