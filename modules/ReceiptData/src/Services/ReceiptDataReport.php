<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use InvalidArgumentException;

final readonly class ReceiptDataReport
{
    /**
     * @param  list<array{vat: string, sale_minor: int, modifying_minor: int}>  $categories
     */
    public function __construct(
        public CarbonImmutable $applicableDate,
        public string $currencyCode,
        public string $serialNumber,
        public array $categories,
        public int $totalMinor,
        public int $saleDocumentCount,
        public int $modifyingDocumentCount,
        public NavEnvironment $environment = NavEnvironment::Sandbox,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): self
    {
        $categories = $payload['categories'] ?? null;

        if (! is_array($categories)
            || ! is_string($payload['applicable_date'] ?? null)
            || ! is_string($payload['currency_code'] ?? null)
            || ! is_string($payload['serial_number'] ?? null)
            || ! is_int($payload['total_minor'] ?? null)
            || ! is_int($payload['sale_document_count'] ?? null)
            || ! is_int($payload['modifying_document_count'] ?? null)
        ) {
            throw new InvalidArgumentException('Stored receipt data report payload is malformed.');
        }

        $rows = [];

        foreach ($categories as $category) {
            if (! is_array($category)
                || ! is_string($category['vat'] ?? null)
                || ! is_int($category['sale_minor'] ?? null)
                || ! is_int($category['modifying_minor'] ?? null)
            ) {
                throw new InvalidArgumentException('Stored receipt data report category is malformed.');
            }

            $rows[] = [
                'vat' => $category['vat'],
                'sale_minor' => $category['sale_minor'],
                'modifying_minor' => $category['modifying_minor'],
            ];
        }

        return new self(
            CarbonImmutable::createFromFormat('!Y-m-d', $payload['applicable_date'], 'Europe/Budapest')
                ?: throw new InvalidArgumentException('Stored receipt data report date is malformed.'),
            $payload['currency_code'],
            $payload['serial_number'],
            $rows,
            $payload['total_minor'],
            $payload['sale_document_count'],
            $payload['modifying_document_count'],
        );
    }

    /**
     * @return array{applicable_date: string, currency_code: string, serial_number: string, categories: list<array{vat: string, sale_minor: int, modifying_minor: int}>, total_minor: int, sale_document_count: int, modifying_document_count: int}
     */
    public function toPayload(): array
    {
        return [
            'applicable_date' => $this->applicableDate->toDateString(),
            'currency_code' => $this->currencyCode,
            'serial_number' => $this->serialNumber,
            'categories' => $this->categories,
            'total_minor' => $this->totalMinor,
            'sale_document_count' => $this->saleDocumentCount,
            'modifying_document_count' => $this->modifyingDocumentCount,
        ];
    }

    public function hash(): string
    {
        return hash('sha256', json_encode($this->toPayload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
