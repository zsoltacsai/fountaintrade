<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class ProductChannelStatus
{
    public const string KIND_FEED = 'feed';

    public const string KIND_STORE = 'store';

    public const string STATE_IN = 'in';

    public const string STATE_PENDING = 'pending';

    public const string STATE_OUT = 'out';

    public const string STATE_PROBLEM = 'problem';

    public const string STATE_UNAVAILABLE = 'unavailable';

    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public string $channel,
        public string $kind,
        public string $name,
        public string $state,
        public array $reasons,
        public string $manageUrl,
    ) {}
}
