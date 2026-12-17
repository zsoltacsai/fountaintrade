<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavProcessingResult
{
    public const string RECEIVED = 'RECEIVED';

    public const string PROCESSING = 'PROCESSING';

    public const string SAVED = 'SAVED';

    public const string DONE = 'DONE';

    public const string ABORTED = 'ABORTED';

    /**
     * @param  list<NavValidationMessage>  $messages
     */
    public function __construct(
        public int $index,
        public string $status,
        public array $messages,
        public ?string $originalRequest = null,
    ) {}

    public function hasLevel(string $level): bool
    {
        foreach ($this->messages as $message) {
            if ($message->level === $level) {
                return true;
            }
        }

        return false;
    }
}
