<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

final readonly class ImportIssue
{
    public function __construct(
        public string $code,
        public ?string $field = null,
        public ImportSeverity $severity = ImportSeverity::Error,
    ) {}

    public function isError(): bool
    {
        return $this->severity === ImportSeverity::Error;
    }

    /**
     * @return array{code: string, field: string|null, severity: string}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'field' => $this->field, 'severity' => $this->severity->value];
    }
}
