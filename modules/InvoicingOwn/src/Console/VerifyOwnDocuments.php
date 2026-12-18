<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\InvoicingOwn\Documents\CanonicalJson;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use JsonException;
use stdClass;

final class VerifyOwnDocuments extends Command
{
    public const string NAME = 'ft:invoicing-own:verify';

    private const int CHUNK = 500;

    private const int MAX_REPORTED = 100;

    protected $signature = self::NAME.' {--tenant= : Verify only this tenant id} {--skip-pdf : Do not read and digest the stored PDFs}';

    protected $description = 'Verify the own invoice documents: payload digests, stored PDF digests, document numbers and gapless series.';

    private int $missingPdfs = 0;

    public function handle(ManagesTenantContext $tenants, InvoicePdfStore $store): int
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
            ->chunkById(self::CHUNK, function ($documents) use (&$problems, &$checked, $tenants, $store): void {
                $files = DB::table('invoicing_own_document_files')->whereIn('document_id', $documents->modelKeys())->get()->keyBy('document_id');

                foreach ($documents as $document) {
                    $checked++;

                    foreach ($this->documentProblems($document) as $problem) {
                        $problems[] = $problem;
                    }

                    $file = $files->get($document->id);

                    if ($this->option('skip-pdf') !== true && $file !== null) {
                        foreach ($this->pdfProblems($document, $file, $tenants, $store) as $problem) {
                            $problems[] = $problem;
                        }
                    }
                }
            });

        foreach ($this->continuityProblems($tenantId) as $problem) {
            $problems[] = $problem;
        }

        foreach ($this->chainProblems($tenantId) as $problem) {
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

        if ($this->missingPdfs > 0) {
            $this->components->warn(sprintf('%d stored PDF(s) could not be read (deleted by retention or missing).', $this->missingPdfs));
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
    private function pdfProblems(OwnDocument $document, stdClass $file, ManagesTenantContext $tenants, InvoicePdfStore $store): array
    {
        $label = sprintf('document %d (tenant %d, %s)', $document->id, $document->tenant_id, $document->document_number);
        $bytes = $tenants->runAs($document->tenant_id, static fn (): ?string => $store->contents($document->invoice_id));

        if ($bytes === null) {
            $this->missingPdfs++;

            return [];
        }

        $problems = [];

        if (! hash_equals((string) $file->sha256, hash('sha256', $bytes))) {
            $problems[] = $label.': stored PDF SHA-256 mismatch';
        }

        if (! hash_equals((string) $file->sha3_512, hash('sha3-512', $bytes))) {
            $problems[] = $label.': stored PDF SHA3-512 mismatch';
        }

        if ((int) $file->bytes !== strlen($bytes)) {
            $problems[] = $label.': stored PDF size mismatch';
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function chainProblems(?int $tenantId): array
    {
        $problems = [];

        $misplaced = DB::table('invoicing_own_documents')
            ->when($tenantId !== null, static fn ($query) => $query->where('tenant_id', $tenantId))
            ->where(static function ($query): void {
                $query->where(static function ($inner): void {
                    $inner->where('type', 'normal')->where(static function ($any): void {
                        $any->whereNotNull('original_document_id')->orWhereNotNull('modification_index');
                    });
                })->orWhere(static function ($inner): void {
                    $inner->where('type', '!=', 'normal')->where(static function ($any): void {
                        $any->whereNull('original_document_id')->orWhereNull('modification_index');
                    });
                });
            })
            ->get(['id', 'tenant_id', 'document_number']);

        foreach ($misplaced as $row) {
            $problems[] = sprintf('document %d (tenant %d, %s): the document type and its original reference disagree', $row->id, $row->tenant_id, $row->document_number);
        }

        $rows = DB::table('invoicing_own_documents as d')
            ->join('invoicing_own_documents as r', 'r.id', '=', 'd.original_document_id')
            ->when($tenantId !== null, static fn ($query) => $query->where('d.tenant_id', $tenantId))
            ->where('d.type', '!=', 'normal')
            ->orderBy('d.original_document_id')
            ->orderBy('d.modification_index')
            ->select([
                'd.id', 'd.tenant_id', 'd.type', 'd.document_number', 'd.original_document_id', 'd.modification_index',
                DB::raw('COALESCE(d.net_minor, d.net_total) as net_total'), DB::raw('COALESCE(d.tax_minor, d.tax_total) as tax_total'), DB::raw('COALESCE(d.gross_minor, d.gross_total) as gross_total'),
                'r.type as root_type', 'r.tenant_id as root_tenant_id', DB::raw('COALESCE(r.net_minor, r.net_total) as root_net'), DB::raw('COALESCE(r.tax_minor, r.tax_total) as root_tax'), DB::raw('COALESCE(r.gross_minor, r.gross_total) as root_gross'),
            ])
            ->cursor();

        $root = null;
        $expected = 1;
        $previous = [0, 0, 0];
        $cancelled = false;

        foreach ($rows as $row) {
            $label = sprintf('document %d (tenant %d, %s)', $row->id, $row->tenant_id, $row->document_number);

            if ($root !== $row->original_document_id) {
                $root = $row->original_document_id;
                $expected = 1;
                $previous = [(int) $row->root_net, (int) $row->root_tax, (int) $row->root_gross];
                $cancelled = false;
            }

            if ($row->root_type !== 'normal' || (int) $row->root_tenant_id !== (int) $row->tenant_id) {
                $problems[] = $label.': the referenced original is not a normal document of the same tenant';
            }

            if ((int) $row->modification_index !== $expected) {
                $problems[] = $label.': the modification index does not follow the previous one';
            }

            if ($cancelled) {
                $problems[] = $label.': a document follows the storno of its original';
            }

            if ($row->type === 'storno') {
                $cancelled = true;

                if ((int) $row->net_total !== -$previous[0] || (int) $row->tax_total !== -$previous[1] || (int) $row->gross_total !== -$previous[2]) {
                    $problems[] = $label.': the storno totals are not the exact negative of the cancelled document';
                }
            }

            $previous = [(int) $row->net_total, (int) $row->tax_total, (int) $row->gross_total];
            $expected = (int) $row->modification_index + 1;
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
