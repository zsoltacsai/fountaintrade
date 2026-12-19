<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

final readonly class ToolResult
{
    /**
     * @param  list<array<string, scalar|null>>  $rows
     * @param  array<string, scalar|null>  $summary
     * @param  list<string>  $untrustedFields
     * @param  list<string>  $invalidFields
     */
    public function __construct(
        public ToolOutcome $outcome,
        public ?string $reason = null,
        public array $rows = [],
        public array $summary = [],
        public bool $truncated = false,
        public array $untrustedFields = [],
        public array $invalidFields = [],
        public ?int $retryAfter = null,
    ) {}

    public static function denied(string $reason): self
    {
        return new self(ToolOutcome::Denied, $reason);
    }

    public static function limited(string $reason, int $retryAfter): self
    {
        return new self(ToolOutcome::Limited, $reason, retryAfter: max(1, $retryAfter));
    }

    public static function error(string $reason): self
    {
        return new self(ToolOutcome::Error, $reason);
    }

    /**
     * @param  list<string>  $fields
     */
    public static function invalid(string $reason, array $fields = []): self
    {
        return new self(ToolOutcome::Invalid, $reason, invalidFields: $fields);
    }

    public function succeeded(): bool
    {
        return $this->outcome === ToolOutcome::Ok;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'outcome' => $this->outcome->value,
            'reason' => $this->reason,
            'rows' => $this->succeeded() ? $this->rows : null,
            'summary' => $this->succeeded() && $this->summary !== [] ? $this->summary : null,
            'truncated' => $this->succeeded() ? $this->truncated : null,
            'untrusted_text_fields' => $this->succeeded() && $this->untrustedFields !== [] ? $this->untrustedFields : null,
            'invalid_fields' => $this->invalidFields !== [] ? $this->invalidFields : null,
            'retry_after' => $this->retryAfter,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
