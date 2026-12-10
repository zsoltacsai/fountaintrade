<?php

declare(strict_types=1);

namespace App\Preflight;

final readonly class CheckResult
{
    public function __construct(
        public string $id,
        public CheckStatus $status,
        public string $message,
    ) {}

    public static function ok(string $id, string $message): self
    {
        return new self($id, CheckStatus::Ok, $message);
    }

    public static function warn(string $id, string $message): self
    {
        return new self($id, CheckStatus::Warn, $message);
    }

    public static function fail(string $id, string $message): self
    {
        return new self($id, CheckStatus::Fail, $message);
    }

    public static function when(bool $passed, string $id, string $okMessage, string $failMessage, CheckStatus $otherwise = CheckStatus::Fail): self
    {
        return $passed ? self::ok($id, $okMessage) : new self($id, $otherwise, $failMessage);
    }
}
