<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use Illuminate\Console\Command;

final class PruneTenantExports extends Command
{
    public const string NAME = 'ft:tenant-exports:prune';

    protected $signature = 'ft:tenant-exports:prune';

    protected $description = 'Delete the workspace data exports whose download window has passed';

    public function handle(TenantLifecycle $lifecycle): int
    {
        $this->info(sprintf('Expired %d workspace export(s).', $lifecycle->pruneExports()));

        return self::SUCCESS;
    }
}
