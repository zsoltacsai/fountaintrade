<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\TaxAuthorityReporter;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSent;
use FountainTrade\Invoicing\Contracts\Country\TaxReportNotSentReason;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcome;
use FountainTrade\Invoicing\Contracts\Country\TaxReportOutcomeKind;
use FountainTrade\Invoicing\Contracts\Country\TaxReportReceipt;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnTaxReport;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class TaxReportProcessor
{
    private const array TERMINAL = [
        TaxReportingState::Accepted,
        TaxReportingState::AcceptedWithWarnings,
        TaxReportingState::Rejected,
        TaxReportingState::Halted,
    ];

    private const array SATISFYING = [TaxReportingState::Accepted, TaxReportingState::AcceptedWithWarnings];

    public function __construct(
        private InvoiceCountryProfileRegistry $profiles,
        private ReportedDocuments $documents,
        private OwnDocumentPdf $pdf,
        private AuditLog $audit,
        private TenantContext $tenants,
        private ReportingGate $gate,
    ) {}

    public function process(int $reportId): void
    {
        $claim = DB::transaction(fn (): ?TaxReportClaim => $this->claim($reportId), attempts: 3);

        if ($claim === null) {
            return;
        }

        $reporter = $this->reporterFor($claim->countryCode);

        if ($reporter === null) {
            $this->defer($claim);

            return;
        }

        if ($claim->step === TaxReportStep::Submit) {
            $this->submit($claim, $reporter);
        } elseif ($claim->step === TaxReportStep::Check) {
            $this->check($claim, $reporter);
        } else {
            $this->recover($claim, $reporter);
        }
    }

    private function claim(int $reportId): ?TaxReportClaim
    {
        $tenantId = (int) $this->tenants->currentTenantId();
        $report = OwnTaxReport::query()->where('tenant_id', $tenantId)->whereKey($reportId)->lockForUpdate()->first();

        if ($report === null || in_array($report->status, self::TERMINAL, true)) {
            return null;
        }

        $now = now()->toImmutable();

        if ($report->next_attempt_at !== null && $report->next_attempt_at->greaterThan($now)) {
            return null;
        }

        $blocker = $this->gate->processingBlocker();

        if ($blocker !== null) {
            $this->pause($report, $blocker, $now);

            return null;
        }

        if ($this->tenantIsHalted($report)) {
            return null;
        }

        $step = $this->stepFor($report, $now);

        if ($step === null) {
            return null;
        }

        $lease = $now->addSeconds(TaxReportSchedule::LEASE_SECONDS);

        if ($step === TaxReportStep::Submit) {
            $report->forceFill([
                'status' => TaxReportingState::Submitting,
                'attempts' => $report->attempts + 1,
                'last_attempt_at' => $now,
                'next_attempt_at' => null,
            ])->save();
        } elseif ($report->status === TaxReportingState::Submitting) {
            $report->forceFill(['status' => TaxReportingState::Unknown, 'next_attempt_at' => $lease])->save();
        } else {
            $report->forceFill(['next_attempt_at' => $lease])->save();
        }

        return new TaxReportClaim($report->id, $report->tenant_id, $report->document_id, $report->country_code, $step, $report->external_reference, $report->first_sent_at, $report->last_attempt_at);
    }

    private function pause(OwnTaxReport $report, string $reason, CarbonImmutable $now): void
    {
        if ($report->status === TaxReportingState::Submitting) {
            return;
        }

        $report->forceFill([
            'last_outcome_code' => $reason,
            'next_attempt_at' => $now->addSeconds(TaxReportSchedule::UNAVAILABLE_WAIT_SECONDS),
        ])->save();

        Log::warning('invoicing-own.tax_report.paused', ['report_id' => $report->id, 'tenant_id' => $report->tenant_id, 'reason' => $reason]);
    }

    private function stepFor(OwnTaxReport $report, CarbonImmutable $now): ?TaxReportStep
    {
        return match ($report->status) {
            TaxReportingState::Pending, TaxReportingState::RetryLater => $this->dependencySatisfied($report) ? TaxReportStep::Submit : null,
            TaxReportingState::AwaitingResult => TaxReportStep::Check,
            TaxReportingState::Unknown => TaxReportStep::Recover,
            TaxReportingState::Submitting => $report->last_attempt_at !== null && $report->last_attempt_at->addSeconds(TaxReportSchedule::STALE_SUBMISSION_SECONDS)->lessThanOrEqualTo($now) ? TaxReportStep::Recover : null,
            default => null,
        };
    }

    private function dependencySatisfied(OwnTaxReport $report): bool
    {
        if ($report->depends_on_report_id === null) {
            return true;
        }

        $parent = OwnTaxReport::query()
            ->where('tenant_id', $report->tenant_id)
            ->where('country_code', $report->country_code)
            ->whereKey($report->depends_on_report_id)
            ->first();
        $original = OwnDocument::query()->where('tenant_id', $report->tenant_id)->whereKey($report->document_id)->value('original_document_id');

        return $parent !== null
            && ($original === null || $parent->document_id === (int) $original)
            && in_array($parent->status, self::SATISFYING, true);
    }

    private function tenantIsHalted(OwnTaxReport $report): bool
    {
        return OwnTaxReport::query()
            ->where('tenant_id', $report->tenant_id)
            ->where('country_code', $report->country_code)
            ->where('status', TaxReportingState::Halted)
            ->exists();
    }

    private function reporterFor(string $countryCode): ?TaxAuthorityReporter
    {
        return $this->profiles->find($countryCode)?->reporter();
    }

    private function submit(TaxReportClaim $claim, TaxAuthorityReporter $reporter): void
    {
        $document = $this->documentOf($claim);

        if ($document === null) {
            $this->settle($claim, TaxReportingState::Submitting, function (OwnTaxReport $report): void {
                $this->reject($report, 'document_missing');
            });

            return;
        }

        try {
            $data = $this->documents->for($document);

            if ($data === null) {
                $this->pdf->attempt($document);
                $data = $this->documents->for($document);
            }
        } catch (UnreadableDocument) {
            $this->settle($claim, TaxReportingState::Submitting, function (OwnTaxReport $report): void {
                $this->reject($report, 'document_unreadable');
            });

            return;
        }

        if ($data === null) {
            $this->settle($claim, TaxReportingState::Submitting, function (OwnTaxReport $report): void {
                $report->forceFill([
                    'status' => TaxReportingState::RetryLater,
                    'attempts' => max(0, $report->attempts - 1),
                    'last_outcome_code' => 'pdf_not_ready',
                    'next_attempt_at' => now()->addSeconds(TaxReportSchedule::PDF_WAIT_SECONDS),
                ])->save();
            });

            return;
        }

        try {
            $receipt = $reporter->submit($data);
        } catch (TaxReportNotSent $notSent) {
            $this->notSent($claim, $notSent);

            return;
        } catch (Throwable $failure) {
            Log::warning('invoicing-own.tax_report.submit_failed', ['report_id' => $claim->reportId, 'exception' => $failure::class]);
            $this->settle($claim, TaxReportingState::Submitting, function (OwnTaxReport $report): void {
                $report->forceFill([
                    'status' => TaxReportingState::Unknown,
                    'last_outcome_code' => 'submit_failed',
                    'checks' => 0,
                    'next_attempt_at' => now()->addSeconds(TaxReportSchedule::unknownDelay($report->attempts)),
                ])->save();
            });

            return;
        }

        $this->settle($claim, TaxReportingState::Submitting, function (OwnTaxReport $report) use ($receipt): void {
            $this->sent($report, $receipt);
        });
    }

    private function notSent(TaxReportClaim $claim, TaxReportNotSent $notSent): void
    {
        $code = $this->code($notSent->reasonCode) ?? 'not_sent';

        $this->settle($claim, TaxReportingState::Submitting, function (OwnTaxReport $report) use ($notSent, $code): void {
            $attempts = max(0, $report->attempts - 1);

            if ($notSent->reason === TaxReportNotSentReason::Halted) {
                $report->forceFill(['attempts' => $attempts]);
                $this->halt($report, $code, TaxReportingState::Pending);

                return;
            }

            if ($notSent->reason === TaxReportNotSentReason::Rejected) {
                $report->forceFill(['attempts' => $attempts]);
                $this->reject($report, $code);

                return;
            }

            $streak = $report->checks + 1;
            $report->forceFill([
                'status' => TaxReportingState::RetryLater,
                'attempts' => $attempts,
                'checks' => $streak,
                'last_outcome_code' => $code,
                'next_attempt_at' => now()->addSeconds(TaxReportSchedule::resubmitDelay($streak)),
            ])->save();
        });
    }

    private function check(TaxReportClaim $claim, TaxAuthorityReporter $reporter): void
    {
        $receipt = $this->receiptOf($claim);

        if ($receipt === null) {
            $this->settle($claim, TaxReportingState::AwaitingResult, function (OwnTaxReport $report): void {
                $report->forceFill(['status' => TaxReportingState::Unknown, 'last_outcome_code' => 'receipt_missing', 'next_attempt_at' => now()])->save();
            });

            return;
        }

        try {
            $outcome = $reporter->check($receipt);
        } catch (Throwable $failure) {
            Log::warning('invoicing-own.tax_report.check_failed', ['report_id' => $claim->reportId, 'exception' => $failure::class]);
            $outcome = new TaxReportOutcome(TaxReportOutcomeKind::RetryLater, 'check_failed');
        }

        $this->settle($claim, TaxReportingState::AwaitingResult, function (OwnTaxReport $report) use ($outcome): void {
            $this->resolved($report, $outcome);
        });
    }

    private function recover(TaxReportClaim $claim, TaxAuthorityReporter $reporter): void
    {
        $document = $this->documentOf($claim);

        try {
            $data = $document === null ? null : $this->documents->for($document);
        } catch (UnreadableDocument) {
            $data = null;
        }

        $sentAt = $claim->lastAttemptAt ?? now()->toImmutable();

        try {
            $receipt = $data === null ? null : $reporter->recover($data, $sentAt);
        } catch (TaxReportNotSent $notSent) {
            $this->settle($claim, null, function (OwnTaxReport $report) use ($notSent): void {
                $code = $this->code($notSent->reasonCode) ?? 'not_sent';

                if ($notSent->reason === TaxReportNotSentReason::Halted) {
                    $this->halt($report, $code, TaxReportingState::Unknown);

                    return;
                }

                if ($notSent->reason === TaxReportNotSentReason::Rejected) {
                    $this->reject($report, $code);

                    return;
                }

                $report->forceFill([
                    'status' => TaxReportingState::Unknown,
                    'last_outcome_code' => $code,
                    'next_attempt_at' => now()->addSeconds(TaxReportSchedule::UNAVAILABLE_WAIT_SECONDS),
                ])->save();
            });

            return;
        } catch (Throwable $failure) {
            Log::warning('invoicing-own.tax_report.recover_failed', ['report_id' => $claim->reportId, 'exception' => $failure::class]);
            $this->settle($claim, null, function (OwnTaxReport $report): void {
                $failures = $report->checks + 1;

                if ($failures >= TaxReportSchedule::MAX_LOOKUP_FAILURES) {
                    $report->forceFill(['checks' => $failures]);
                    $this->halt($report, 'recovery_attempts_exhausted', TaxReportingState::Unknown);

                    return;
                }

                $report->forceFill([
                    'status' => TaxReportingState::Unknown,
                    'checks' => $failures,
                    'last_outcome_code' => 'recover_failed',
                    'next_attempt_at' => now()->addSeconds(TaxReportSchedule::unknownDelay($failures)),
                ])->save();
            });

            return;
        }

        if ($data === null) {
            $this->settle($claim, null, function (OwnTaxReport $report): void {
                $report->forceFill([
                    'status' => TaxReportingState::Unknown,
                    'last_outcome_code' => 'document_not_ready',
                    'next_attempt_at' => now()->addSeconds(TaxReportSchedule::PDF_WAIT_SECONDS),
                ])->save();
            });

            return;
        }

        $this->settle($claim, null, function (OwnTaxReport $report) use ($receipt): void {
            if ($receipt === null) {
                if ($report->attempts >= TaxReportSchedule::MAX_SUBMISSIONS) {
                    $this->halt($report, 'submission_attempts_exhausted', TaxReportingState::Pending);

                    return;
                }

                $report->forceFill([
                    'status' => TaxReportingState::Pending,
                    'checks' => 0,
                    'last_outcome_code' => 'not_found_at_authority',
                    'next_attempt_at' => now()->addSeconds(TaxReportSchedule::resubmitDelay($report->attempts)),
                ])->save();

                return;
            }

            $this->sent($report, $receipt);
        });
    }

    private function sent(OwnTaxReport $report, TaxReportReceipt $receipt): void
    {
        $report->forceFill([
            'status' => TaxReportingState::AwaitingResult,
            'external_reference' => mb_substr($receipt->reference, 0, 255),
            'first_sent_at' => $report->first_sent_at ?? $receipt->sentAt,
            'checks' => 0,
            'last_outcome_code' => null,
            'next_attempt_at' => now()->addSeconds(TaxReportSchedule::checkDelay(0)),
        ])->save();
    }

    private function resolved(OwnTaxReport $report, TaxReportOutcome $outcome): void
    {
        $code = $this->code($outcome->code);
        $messages = $this->codes($outcome->messageCodes);

        if ($outcome->kind === TaxReportOutcomeKind::Accepted) {
            $this->finish($report, TaxReportingState::Accepted, $code, []);
        } elseif ($outcome->kind === TaxReportOutcomeKind::AcceptedWithWarnings) {
            $this->finish($report, TaxReportingState::AcceptedWithWarnings, $code, $messages);
        } elseif ($outcome->kind === TaxReportOutcomeKind::Rejected) {
            $this->finish($report, TaxReportingState::Rejected, $code, $messages);
        } elseif ($outcome->kind === TaxReportOutcomeKind::Halted) {
            $this->halt($report, $code, TaxReportingState::AwaitingResult);
        } else {
            $report->forceFill([
                'status' => TaxReportingState::AwaitingResult,
                'checks' => $report->checks + 1,
                'last_outcome_code' => $code,
                'next_attempt_at' => now()->addSeconds(TaxReportSchedule::checkDelay($report->checks + 1)),
            ])->save();
        }
    }

    /**
     * @param  list<string>  $messages
     */
    private function finish(OwnTaxReport $report, TaxReportingState $state, ?string $code, array $messages): void
    {
        $report->forceFill([
            'status' => $state,
            'accepted_at' => $state === TaxReportingState::Rejected ? null : now(),
            'last_outcome_code' => $code,
            'message_codes' => $messages === [] ? null : $messages,
            'next_attempt_at' => null,
        ])->save();

        $this->record('invoicing-own.tax_report.'.$state->value, $report, ['code' => $code, 'messages' => $messages, 'attempts' => $report->attempts]);
    }

    private function halt(OwnTaxReport $report, ?string $code, TaxReportingState $resume): void
    {
        $report->forceFill([
            'resume_status' => $resume,
            'status' => TaxReportingState::Halted,
            'last_outcome_code' => $code,
            'next_attempt_at' => null,
        ])->save();

        Log::critical('invoicing-own.tax_report.halted', ['report_id' => $report->id, 'tenant_id' => $report->tenant_id, 'code' => $code]);
        $this->record('invoicing-own.tax_report.halted', $report, ['code' => $code, 'attempts' => $report->attempts]);
    }

    private function reject(OwnTaxReport $report, string $code): void
    {
        $this->finish($report, TaxReportingState::Rejected, $code, []);
    }

    private function defer(TaxReportClaim $claim): void
    {
        $this->settle($claim, null, function (OwnTaxReport $report) use ($claim): void {
            $report->forceFill([
                'status' => $claim->step === TaxReportStep::Submit ? TaxReportingState::RetryLater : $report->status,
                'attempts' => $claim->step === TaxReportStep::Submit ? max(0, $report->attempts - 1) : $report->attempts,
                'last_outcome_code' => 'reporter_unavailable',
                'next_attempt_at' => now()->addSeconds(TaxReportSchedule::UNAVAILABLE_WAIT_SECONDS),
            ])->save();
        });

        Log::error('invoicing-own.tax_report.reporter_unavailable', ['report_id' => $claim->reportId, 'country' => $claim->countryCode]);
    }

    private function documentOf(TaxReportClaim $claim): ?OwnDocument
    {
        return OwnDocument::query()->where('tenant_id', $claim->tenantId)->whereKey($claim->documentId)->first();
    }

    private function receiptOf(TaxReportClaim $claim): ?TaxReportReceipt
    {
        if ($claim->externalReference === null || $claim->firstSentAt === null) {
            return null;
        }

        return new TaxReportReceipt($claim->externalReference, $claim->firstSentAt);
    }

    /**
     * @param  callable(OwnTaxReport): mixed  $apply
     */
    private function settle(TaxReportClaim $claim, ?TaxReportingState $expected, callable $apply): void
    {
        DB::transaction(function () use ($claim, $expected, $apply): void {
            $report = OwnTaxReport::query()->where('tenant_id', $claim->tenantId)->whereKey($claim->reportId)->lockForUpdate()->first();

            if ($report === null || in_array($report->status, self::TERMINAL, true) || ($expected !== null && $report->status !== $expected)) {
                return;
            }

            $apply($report);
        }, attempts: 3);
    }

    private function code(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return preg_match('/^[A-Za-z0-9_.:\-]{1,64}$/', $code) === 1 ? $code : 'unrecognised_code';
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function codes(array $codes): array
    {
        $clean = [];

        foreach ($codes as $code) {
            $accepted = $this->code($code);

            if ($accepted !== null && ! in_array($accepted, $clean, true)) {
                $clean[] = $accepted;
            }
        }

        return array_slice($clean, 0, 20);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, OwnTaxReport $report, array $context): void
    {
        $document = OwnDocument::query()->where('tenant_id', $report->tenant_id)->whereKey($report->document_id)->first();

        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $report->tenant_id,
            subjectType: 'invoicing_own_document',
            subjectId: $report->document_id,
            context: ['document_number' => $document?->document_number, 'country' => $report->country_code, ...$context],
            occurredAt: now()->toImmutable(),
        ));
    }
}
