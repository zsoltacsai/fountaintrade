<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

use InvalidArgumentException;

final readonly class ImportChange
{
    /**
     * @param  array<string, scalar|null>  $before
     */
    public function __construct(
        public ImportOutcome $action,
        public int|string $entityId,
        public array $before,
        public string $afterHash,
    ) {
        if (! in_array($action, [ImportOutcome::Created, ImportOutcome::Updated], true)) {
            throw new InvalidArgumentException('An import change can only describe a created or an updated record.');
        }
    }

    /**
     * @param  array<string, scalar|null>  $values
     */
    public static function fingerprint(array $values): string
    {
        ksort($values);

        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (string) config('app.key'));
    }

    public function matches(string $fingerprint): bool
    {
        return hash_equals($this->afterHash, $fingerprint);
    }
}
