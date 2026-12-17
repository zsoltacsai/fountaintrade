<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavValidationMessage
{
    public const string ERROR = 'ERROR';

    public const string WARN = 'WARN';

    public const string INFO = 'INFO';

    public function __construct(
        public string $level,
        public ?string $code,
        public ?string $pointerTag,
        public ?int $pointerLine,
    ) {}

    /**
     * @return array{level: string, code: string|null, tag: string|null, line: int|null}
     */
    public function toArray(): array
    {
        return ['level' => $this->level, 'code' => $this->code, 'tag' => $this->pointerTag, 'line' => $this->pointerLine];
    }
}
