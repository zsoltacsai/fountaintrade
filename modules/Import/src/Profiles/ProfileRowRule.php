<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileRowRule
{
    public const string SKIP = 'skip';

    public const string FAIL = 'fail';

    /**
     * @param  list<ProfileCondition>  $conditions
     * @param  array{key: string, value: string}|null  $option
     */
    public function __construct(
        public string $reason,
        public string $action,
        public array $conditions,
        public ?array $option = null,
        public ?string $code = null,
        public ?string $field = null,
    ) {}
}
