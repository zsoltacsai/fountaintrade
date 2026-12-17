<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OwnTaxReportCorrectionTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    public function test_the_storno_waits_for_the_delayed_acceptance_of_its_original_and_then_carries_its_correction(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->willReturn(TaxReportOutcomeKind::RetryLater, 'PROCESSING');
        $original = $this->issueInvoice($tenantId, 'corr-original');
        $this->issueStorno($tenantId, $original, 'corr-storno');

        $parent = $this->processReport($this->taxReport(0));
        $this->makeDue($parent);
        $parent = $this->processReport($parent);

        $this->assertSame(TaxReportingState::AwaitingResult, $parent->status);
        $this->assertSame('PROCESSING', $parent->last_outcome_code);

        $child = $this->processReport($this->taxReport(1));

        $this->assertSame(TaxReportingState::Pending, $child->status);
        $this->assertCount(1, $reporter->submitted);

        $this->makeDue($parent);
        $parent = $this->processReport($parent);
        $this->assertSame(TaxReportingState::Accepted, $parent->status);

        $child = $this->processReport($child);

        $this->assertSame(TaxReportingState::AwaitingResult, $child->status);
        $this->assertCount(2, $reporter->submitted);
        $this->assertNull($reporter->documents[0]->correction);
        $correction = $reporter->documents[1]->correction;
        $this->assertNotNull($correction);
        $this->assertSame(1, $correction?->modificationIndex);
        $this->assertCount(3, $correction?->lines ?? []);
        $this->assertSame($reporter->documents[0]->documentNumber, $reporter->documents[1]->originalDocumentNumber);
    }
}
