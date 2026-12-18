<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOutage;
use FountainTrade\Invoicing\Contracts\Country\IssuedDocumentData;
use FountainTrade\Invoicing\Contracts\Country\ReportsAuthorityOutages;
use FountainTrade\Invoicing\Contracts\Country\SupersedesRejectedReports;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcome;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;
use RuntimeException;
use Throwable;

final class ScriptedTaxAuthorityReporter implements ReportsAuthorityOutages, SupersedesRejectedReports, TaxAuthorityReporter
{
    /**
     * @var list<string>
     */
    public array $superseded = [];

    /**
     * @var list<AuthorityOutage>
     */
    public array $outages = [];

    /**
     * @var list<string>
     */
    public array $submitted = [];

    /**
     * @var list<IssuedDocumentData>
     */
    public array $documents = [];

    public int $checks = 0;

    public int $recoveries = 0;

    public ?Throwable $submitFailure = null;

    public ?Throwable $checkFailure = null;

    public ?Throwable $recoverFailure = null;

    public ?string $recoverableReference = null;

    /**
     * @var list<TaxReportOutcome>
     */
    private array $outcomes = [];

    public function supersedeRejected(int $tenantId, string $documentNumber): void
    {
        $this->superseded[] = $documentNumber;
    }

    public function outagesSince(int $tenantId, CarbonImmutable $since): array
    {
        return $this->outages;
    }

    /**
     * @param  list<string>  $messageCodes
     */
    public function willReturn(TaxReportOutcomeKind $kind, ?string $code = null, array $messageCodes = []): self
    {
        $this->outcomes[] = new TaxReportOutcome($kind, $code, $messageCodes);

        return $this;
    }

    public function failSubmit(): self
    {
        $this->submitFailure = new RuntimeException('connection lost');

        return $this;
    }

    public function submit(IssuedDocumentData $document): TaxReportReceipt
    {
        $this->submitted[] = $document->documentNumber;
        $this->documents[] = $document;

        if ($this->submitFailure !== null) {
            throw $this->submitFailure;
        }

        return new TaxReportReceipt('ref-'.$document->documentNumber, CarbonImmutable::now());
    }

    public function check(TaxReportReceipt $receipt): TaxReportOutcome
    {
        $this->checks++;

        if ($this->checkFailure !== null) {
            throw $this->checkFailure;
        }

        return array_shift($this->outcomes) ?? new TaxReportOutcome(TaxReportOutcomeKind::Accepted);
    }

    public function recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt
    {
        $this->recoveries++;

        if ($this->recoverFailure !== null) {
            throw $this->recoverFailure;
        }

        return $this->recoverableReference === null ? null : new TaxReportReceipt($this->recoverableReference, $sentAt);
    }
}
