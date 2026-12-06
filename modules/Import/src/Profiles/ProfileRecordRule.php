<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileRecordRule
{
    public const string DROP_SHORT_DIGITS = 'drop_short_digits';

    public const string SKIP_WHEN_ZERO = 'skip_when_zero';

    public const string DERIVE_VAT_RATE = 'derive_vat_rate';

    public const array TYPES = [self::DROP_SHORT_DIGITS, self::SKIP_WHEN_ZERO, self::DERIVE_VAT_RATE];

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public string $type,
        public array $parameters,
    ) {}
}
