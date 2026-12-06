<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportTemplate;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ImportAudit
{
    public function __construct(
        private AuditLog $audit,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, scalar|null>  $context
     */
    public function record(string $action, ImportRun $run, ?int $actorId, array $context = []): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $action,
                tenantId: $run->tenant_id,
                actorId: $actorId,
                subjectType: 'import_run',
                subjectId: $run->id,
                context: ['target' => $run->target, ...$context],
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', ['event' => $action, 'error' => $exception::class]);
        }
    }

    public function recordTemplate(string $action, ImportTemplate $template, ?int $actorId): void
    {
        try {
            $this->audit->record(new AuditEntry(
                action: $action,
                tenantId: $template->tenant_id,
                actorId: $actorId,
                subjectType: 'import_template',
                subjectId: $template->id,
                context: ['target' => $template->target],
            ));
        } catch (Throwable $exception) {
            $this->logger->error('audit.event_failed', ['event' => $action, 'error' => $exception::class]);
        }
    }

    /**
     * @return array<string, int>
     */
    public static function counters(ImportRun $run): array
    {
        return [
            'rows_total' => $run->rows_total,
            'created' => $run->rows_created,
            'updated' => $run->rows_updated,
            'unchanged' => $run->rows_unchanged,
            'skipped' => $run->rows_skipped,
            'failed' => $run->rows_failed,
            'warnings' => $run->rows_warning,
        ];
    }
}
