<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use FountainTrade\InvoicingOwn\Documents\CanonicalJson;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use JsonException;

final class VerifyOwnDocuments extends Command
{
    public const string NAME = 'ft:invoicing-own:verify';

    private const int CHUNK = 500;

    private const int MAX_REPORTED = 100;

    protected $signature = self::NAME.' {--tenant= : Verify only this tenant id}';

    protected $description = 'Verify the own invoice documents: payload digests, document numbers and gapless series.';

    public function handle(): int
    {
        $tenant = $this->option('tenant');
        $tenantId = is_string($tenant) && ctype_digit($tenant) ? (int) $tenant : null;

        if ($tenant !== null && $tenantId === null) {
            $this->components->error('The tenant option must be a numeric id.');

            return self::INVALID;
        }

        $problems = [];
        $checked = 0;

        OwnDocument::withoutTenantScope()
            ->when($tenantId !== null, static fn ($query) => $query->where('tenant_id', $tenantId))
            ->chunkById(self::CHUNK, function ($documents) use (&$problems, &$checked): void {
                foreach ($documents as $document) {
                    $checked++;

                    foreach ($this->documentProblems($document) as $problem) {
                        $problems[] = $problem;
                    }
                }
            });

        foreach ($this->continuityProblems($tenantId) as $problem) {
            $problems[] = $problem;
        }

        foreach (array_slice($problems, 0, self::MAX_REPORTED) as $problem) {
            $this->components->error($problem);
        }

        if (count($problems) > self::MAX_REPORTED) {
            $this->components->error(sprintf('%d more problem(s) not listed.', count($problems) - self::MAX_REPORTED));
        }

        if ($problems !== []) {
            return self::FAILURE;
        }

        $this->components->info(sprintf('Own documents verified: %d.', $checked));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function documentProblems(OwnDocument $document): array
    {
        $problems = [];
        $label = sprintf('document %d (tenant %d, %s)', $document->id, $document->tenant_id, $document->document_number);

        if (! hash_equals($document->payload_sha256, CanonicalJson::hash($document->payload))) {
            $problems[] = $label.': payload digest mismatch';
        }

        try {
            $decoded = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [...$problems, $label.': payload is not valid JSON'];
        }

        if (! is_array($decoded) || CanonicalJson::encode($decoded) !== $document->payload) {
            $problems[] = $label.': payload is not canonical';
        }

        if (($decoded['document']['number'] ?? null) !== $document->document_number) {
            $problems[] = $label.': payload number differs from the document number';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function continuityProblems(?int $tenantId): array
    {
        $problems = [];

        $series = OwnSeries::withoutTenantScope()
            ->when($tenantId !== null, static fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderBy('id')
            ->get();

        foreach ($series as $item) {
            $row = DB::table('invoicing_own_documents')
                ->where('tenant_id', $item->tenant_id)
                ->where('series_id', $item->id)
                ->selectRaw('count(*) as total, min(sequence_number) as lowest, max(sequence_number) as highest')
                ->first();

            $total = (int) ($row->total ?? 0);
            $highest = (int) ($row->highest ?? 0);
            $label = sprintf('series %d (tenant %d, %s)', $item->id, $item->tenant_id, $item->prefix);

            if ($total > 0 && ((int) $row->lowest !== 1 || $total !== $highest)) {
                $problems[] = $label.': the sequence has a gap or does not start at 1';
            }

            if ($item->next_sequence !== $highest + 1) {
                $problems[] = $label.': the counter does not follow the last issued number';
            }
        }

        return $problems;
    }
}
