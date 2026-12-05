<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

final readonly class ApiOutcome
{
    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function __construct(
        public int $status,
        public array $body,
        public array $headers,
        public ?string $errorCode,
        public ?int $invoiceId,
        public bool $replayed,
    ) {}

    /**
     * @param  array<string, mixed>  $body
     */
    public static function ok(int $status, array $body, ?int $invoiceId = null, bool $replayed = false): self
    {
        return new self($status, $body, [], null, $invoiceId, $replayed);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function error(int $status, string $code, string $message, array $details = [], array $headers = [], ?int $invoiceId = null): self
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return new self($status, ['error' => $error], $headers, $code, $invoiceId, false);
    }

    public function asReplay(): self
    {
        return new self($this->status, $this->body, $this->headers, $this->errorCode, $this->invoiceId, true);
    }
}
