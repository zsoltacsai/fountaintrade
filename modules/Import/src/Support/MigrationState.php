<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

use FountainTrade\Import\Models\ImportRun;

enum MigrationState: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Done = 'done';
    case DoneWithErrors = 'done_with_errors';
    case NeedsAttention = 'needs_attention';
    case Reverted = 'reverted';

    public static function fromRun(?ImportRun $run): self
    {
        if ($run === null) {
            return self::NotStarted;
        }

        if ($run->isStalled()) {
            return self::NeedsAttention;
        }

        return match ($run->status) {
            ImportStatus::Queued, ImportStatus::Running, ImportStatus::Reverting => self::InProgress,
            ImportStatus::Completed => self::Done,
            ImportStatus::CompletedWithErrors => self::DoneWithErrors,
            ImportStatus::Reverted => self::Reverted,
            ImportStatus::Failed, ImportStatus::Cancelled, ImportStatus::PartiallyReverted => self::NeedsAttention,
            default => self::NotStarted,
        };
    }

    /**
     * @return list<ImportStatus>
     */
    public static function appliedStatuses(): array
    {
        return [
            ImportStatus::Queued,
            ImportStatus::Running,
            ImportStatus::Reverting,
            ImportStatus::Completed,
            ImportStatus::CompletedWithErrors,
            ImportStatus::Failed,
            ImportStatus::Cancelled,
            ImportStatus::Reverted,
            ImportStatus::PartiallyReverted,
        ];
    }

    /**
     * @return list<ImportStatus>
     */
    public static function draftStatuses(): array
    {
        return [
            ImportStatus::Uploaded,
            ImportStatus::Mapped,
            ImportStatus::Validating,
            ImportStatus::Validated,
            ImportStatus::ValidationFailed,
            ImportStatus::DryRunning,
            ImportStatus::DryRunDone,
        ];
    }

    public function isDone(): bool
    {
        return $this === self::Done || $this === self::DoneWithErrors;
    }
}
