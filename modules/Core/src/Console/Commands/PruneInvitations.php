<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Privacy\ChunkedDeleter;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;

final class PruneInvitations extends Command
{
    public const string NAME = 'ft:invitations:prune';

    protected $signature = 'ft:invitations:prune
        {--days= : Days kept after the expiry or the acceptance instead of core_retention.invitation_grace_days}
        {--dry-run : Report the number of invitations that would be deleted}';

    protected $description = 'Delete the workspace invitations that expired or were accepted long ago';

    public function handle(ConfigRepository $config, DatabaseManager $database, ChunkedDeleter $deleter): int
    {
        $option = $this->option('days') ?? $config->get('core_retention.invitation_grace_days', 30);
        $days = is_numeric($option) ? (int) $option : 0;

        if ($days <= 0) {
            $this->info('Invitation retention is disabled.');

            return self::SUCCESS;
        }

        $cutoff = CarbonImmutable::now()->subDays($days)->format('Y-m-d H:i:s');
        $connection = $database->connection();

        $query = static fn (): Builder => $connection->table('core_tenant_invitations')->where(
            static fn (Builder $where) => $where
                ->where(static fn (Builder $accepted) => $accepted->whereNotNull('accepted_at')->where('accepted_at', '<', $cutoff))
                ->orWhere(static fn (Builder $open) => $open->whereNull('accepted_at')->where('expires_at', '<', $cutoff)),
        );

        if ($this->option('dry-run') === true) {
            $this->info(sprintf('Would delete %d invitations.', $deleter->count($query)));

            return self::SUCCESS;
        }

        $this->info(sprintf('Deleted %d invitations.', $deleter->delete($query)));

        return self::SUCCESS;
    }
}
