<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Console;

use FountainTrade\InvoicingOwn\Models\OwnExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class PruneOwnExports extends Command
{
    public const string NAME = 'ft:invoicing-own:prune-exports';

    protected $signature = self::NAME;

    protected $description = 'Delete the files of expired own invoicer exports and mark the export rows expired.';

    public function handle(): int
    {
        $pruned = 0;

        $expired = DB::table('invoicing_own_exports')
            ->where('status', OwnExport::READY)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'file_path']);

        foreach ($expired as $row) {
            if (is_string($row->file_path) && $row->file_path !== '') {
                Storage::disk((string) config('invoicing-own.exports.disk'))->delete($row->file_path);
            }

            DB::table('invoicing_own_exports')->where('id', $row->id)->update(['status' => OwnExport::EXPIRED, 'file_path' => null]);
            $pruned++;
        }

        $this->components->info(sprintf('Expired exports pruned: %d.', $pruned));

        return self::SUCCESS;
    }
}
