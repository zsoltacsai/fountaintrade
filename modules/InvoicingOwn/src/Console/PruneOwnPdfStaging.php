<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class PruneOwnPdfStaging extends Command
{
    public const string NAME = 'ft:invoicing-own:prune-pdf-staging';

    public const int MAX_PER_RUN = 2000;

    protected $signature = self::NAME;

    protected $description = 'Delete the staged PDF bytes of documents whose PDF is already stored.';

    public function handle(): int
    {
        $disk = Storage::disk((string) config('invoicing-own.pdf.staging_disk'));
        $minimumAge = now()->subHours(max(1, (int) config('invoicing-own.pdf.staging_retention_hours', 24)))->getTimestamp();
        $pruned = 0;
        $inspected = 0;

        try {
            $paths = $disk->allFiles('own-pdf-staging');
        } catch (Throwable) {
            $this->components->error('The staging area cannot be listed.');

            return self::FAILURE;
        }

        foreach ($paths as $path) {
            if (++$inspected > self::MAX_PER_RUN) {
                break;
            }

            if (preg_match('#^own-pdf-staging/(\d+)/(\d+)-[0-9a-f]{12}\.stage$#D', $path, $matches) !== 1) {
                continue;
            }

            try {
                if ($disk->lastModified($path) > $minimumAge) {
                    continue;
                }

                $stored = DB::table('invoicing_own_document_files')
                    ->where('tenant_id', (int) $matches[1])
                    ->where('document_id', (int) $matches[2])
                    ->exists();

                if ($stored) {
                    $disk->delete($path);
                    $pruned++;
                }
            } catch (Throwable) {
                continue;
            }
        }

        $this->components->info(sprintf('Staged PDFs pruned: %d.', $pruned));

        return self::SUCCESS;
    }
}
