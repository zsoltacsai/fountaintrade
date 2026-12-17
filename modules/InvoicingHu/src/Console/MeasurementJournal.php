<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use Illuminate\Support\Facades\Storage;

final class MeasurementJournal
{
    private const string DIRECTORY = 'nav-measurements';

    /**
     * @var array<string, array{number: string, operation: string, xml: string, hash: string|null, request_id: string, state: string, transaction_id: string|null, sent_at: string|null}>
     */
    private array $steps = [];

    private function __construct(private readonly string $path) {}

    public static function open(int $tenantId, string $run): self
    {
        $journal = new self(self::DIRECTORY.'/'.$tenantId.'-'.$run.'.json');
        $disk = Storage::disk('local');

        if ($disk->exists($journal->path)) {
            $decoded = json_decode((string) $disk->get($journal->path), true);
            $journal->steps = is_array($decoded) ? $decoded : [];
        }

        return $journal;
    }

    /**
     * @return array{number: string, operation: string, xml: string, hash: string|null, request_id: string, state: string, transaction_id: string|null, sent_at: string|null}|null
     */
    public function step(string $name): ?array
    {
        return $this->steps[$name] ?? null;
    }

    /**
     * @param  array{number: string, operation: string, xml: string, hash: string|null, request_id: string, state: string, transaction_id: string|null, sent_at: string|null}  $entry
     */
    public function put(string $name, array $entry): void
    {
        $this->steps[$name] = $entry;
        Storage::disk('local')->put($this->path, (string) json_encode($this->steps, JSON_THROW_ON_ERROR));
    }
}
