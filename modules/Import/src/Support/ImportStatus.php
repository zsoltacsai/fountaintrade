<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

enum ImportStatus: string
{
    case Uploaded = 'uploaded';
    case Mapped = 'mapped';
    case Validating = 'validating';
    case Validated = 'validated';
    case ValidationFailed = 'validation_failed';
    case DryRunning = 'dry_running';
    case DryRunDone = 'dry_run_done';
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function isActive(): bool
    {
        return in_array($this, [self::Validating, self::DryRunning, self::Queued, self::Running], true);
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::CompletedWithErrors, self::Failed, self::Cancelled, self::Expired], true);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Uploaded, self::Mapped, self::Validated, self::ValidationFailed, self::DryRunDone], true);
    }

    public function canStart(): bool
    {
        return in_array($this, [self::Validated, self::DryRunDone], true);
    }
}
