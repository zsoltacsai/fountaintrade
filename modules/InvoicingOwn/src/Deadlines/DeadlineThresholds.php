<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Deadlines;

final readonly class DeadlineThresholds
{
    public const int AUTHORITY_REPORTING_LIMIT_HOURS = 48;

    public const int MAX_REJECTED_WORKING_DAYS = 10;

    public function __construct(
        public int $stuckHours,
        public int $blockHours,
        public int $urgentHours,
        public int $rejectedWorkingDays,
    ) {}

    /**
     * @throws InvalidDeadlineThresholds
     */
    public static function fromConfig(): self
    {
        $stuck = self::integer('stuck_hours');
        $block = self::integer('block_hours');
        $urgent = self::integer('urgent_hours');
        $rejected = self::integer('rejected_working_days');

        if ($stuck >= $block) {
            throw new InvalidDeadlineThresholds('stuck_hours');
        }

        if ($block >= $urgent) {
            throw new InvalidDeadlineThresholds('block_hours');
        }

        if ($urgent >= self::AUTHORITY_REPORTING_LIMIT_HOURS) {
            throw new InvalidDeadlineThresholds('urgent_hours');
        }

        if ($rejected > self::MAX_REJECTED_WORKING_DAYS) {
            throw new InvalidDeadlineThresholds('rejected_working_days');
        }

        return new self($stuck, $block, $urgent, $rejected);
    }

    private static function integer(string $name): int
    {
        $value = config('invoicing-own.deadlines.'.$name);

        if (! is_int($value) || $value < 1) {
            throw new InvalidDeadlineThresholds($name);
        }

        return $value;
    }
}
