<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use RuntimeException;
use Throwable;

final class TaxReportNotSent extends RuntimeException
{
    public function __construct(
        public readonly TaxReportNotSentReason $reason,
        public readonly string $reasonCode,
        ?Throwable $previous = null,
    ) {
        parent::__construct('The report was certainly not sent to the tax authority.', 0, $previous);
    }

    public static function retryLater(string $code, ?Throwable $previous = null): self
    {
        return new self(TaxReportNotSentReason::RetryLater, $code, $previous);
    }

    public static function rejected(string $code, ?Throwable $previous = null): self
    {
        return new self(TaxReportNotSentReason::Rejected, $code, $previous);
    }

    public static function halted(string $code, ?Throwable $previous = null): self
    {
        return new self(TaxReportNotSentReason::Halted, $code, $previous);
    }
}
