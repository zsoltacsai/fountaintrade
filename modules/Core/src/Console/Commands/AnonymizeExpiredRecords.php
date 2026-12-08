<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Privacy\ExpiredRecordRetention;
use Illuminate\Console\Command;

final class AnonymizeExpiredRecords extends Command
{
    public const string NAME = 'ft:retention:anonymize-expired';

    protected $signature = 'ft:retention:anonymize-expired
        {--dry-run : List the workspaces and rules that would be processed, without changing anything}';

    protected $description = 'Anonymize the personal data on accounting records whose statutory retention period has passed';

    public function handle(ExpiredRecordRetention $retention): int
    {
        $results = $retention->anonymizeExpired(dryRun: $this->option('dry-run') === true);

        foreach ($results as $result) {
            $this->line(sprintf(
                'workspace %d, rule %s, before %s: %s',
                $result['tenant_id'],
                $result['rule'],
                $result['cutoff'],
                $result['outcome'] === null ? 'would be processed' : sprintf('%d anonymized', $result['outcome']->anonymized),
            ));
        }

        $this->info(sprintf('%d workspace/rule pair(s) processed.', count($results)));

        return self::SUCCESS;
    }
}
