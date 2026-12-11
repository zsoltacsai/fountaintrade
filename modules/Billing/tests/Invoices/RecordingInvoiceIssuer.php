<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Invoices;

use FountainTrade\Billing\Invoices\InvoiceIssuance;
use FountainTrade\Billing\Invoices\InvoiceIssuanceStatus;
use FountainTrade\Billing\Invoices\InvoiceRequest;
use FountainTrade\Billing\Invoices\PlatformInvoiceIssuer;
use RuntimeException;

final class RecordingInvoiceIssuer implements PlatformInvoiceIssuer
{
    /**
     * @var list<InvoiceRequest>
     */
    public array $requests = [];

    public function __construct(
        private readonly InvoiceIssuanceStatus|RuntimeException $result,
        private readonly ?string $invoicingId = null,
        private readonly ?string $pdf = null,
    ) {}

    public function request(InvoiceRequest $request): InvoiceIssuance
    {
        $this->requests[] = $request;

        if ($this->result instanceof RuntimeException) {
            throw $this->result;
        }

        return new InvoiceIssuance($this->result, $this->invoicingId);
    }

    public function pdf(string $invoicingInvoiceId): ?string
    {
        return $this->pdf;
    }
}
