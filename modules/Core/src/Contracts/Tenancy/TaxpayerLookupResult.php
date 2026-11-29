<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

final readonly class TaxpayerLookupResult
{
    public function __construct(
        public TaxpayerLookupStatus $status,
        public ?TaxpayerData $taxpayer = null,
        public ?string $message = null,
    ) {}

    public static function found(TaxpayerData $taxpayer, ?string $message = null): self
    {
        return new self(
            status: TaxpayerLookupStatus::Found,
            taxpayer: $taxpayer,
            message: $message,
        );
    }

    public static function notFound(string $message): self
    {
        return new self(
            status: TaxpayerLookupStatus::NotFound,
            message: $message,
        );
    }

    public static function notConfigured(string $message): self
    {
        return new self(
            status: TaxpayerLookupStatus::NotConfigured,
            message: $message,
        );
    }

    public static function unavailable(string $message): self
    {
        return new self(
            status: TaxpayerLookupStatus::Unavailable,
            message: $message,
        );
    }

    /**
     * @return array{status: string, message: string|null, taxpayer: array<string, string|null>|null}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'message' => $this->message,
            'taxpayer' => $this->taxpayer?->toArray(),
        ];
    }
}
