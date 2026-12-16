<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;

final readonly class ReceiptSubmissionVerifier
{
    public const string UNCHANGED = 'unchanged';

    public const string DRIFTED = 'drifted';

    public const string RECOVERED = 'recovered';

    public const string UNVERIFIABLE = 'unverifiable';

    public function __construct(
        private BuildReceiptDataReport $reports,
        private ReceiptSubmissionAuditor $auditor,
    ) {}

    public function verify(ReceiptSubmission $submission): string
    {
        if (! in_array($submission->status, [ReceiptSubmissionStatus::Submitted, ReceiptSubmissionStatus::NeedsCorrection], true)) {
            return self::UNCHANGED;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $submission->applicable_date->format('Y-m-d'), 'Europe/Budapest');

        if (! $date instanceof CarbonImmutable) {
            return self::UNVERIFIABLE;
        }

        try {
            $current = $this->reports->forDate($date);
        } catch (ReceiptSubmissionBlocked $blocked) {
            if ($blocked->requirements !== ['nothing_to_report']) {
                return self::UNVERIFIABLE;
            }

            $current = null;
        } catch (ReceiptDataPreviewUnavailable) {
            return self::UNVERIFIABLE;
        }

        if ($current !== null && hash_equals($submission->payload_hash, $current->hash())) {
            return $submission->status === ReceiptSubmissionStatus::NeedsCorrection && $this->transition($submission, ReceiptSubmissionStatus::NeedsCorrection, ReceiptSubmissionStatus::Submitted)
                ? $this->recovered($submission)
                : self::UNCHANGED;
        }

        if ($submission->status === ReceiptSubmissionStatus::NeedsCorrection || ! $this->transition($submission, ReceiptSubmissionStatus::Submitted, ReceiptSubmissionStatus::NeedsCorrection)) {
            return self::UNCHANGED;
        }

        $stored = ReceiptDataReport::fromPayload($submission->payload);
        $this->auditor->record($submission->refresh(), ReceiptSubmissionStatus::NeedsCorrection->value, [
            'stored_hash' => $submission->payload_hash,
            'stored_total_minor' => $stored->totalMinor,
            'stored_sale_documents' => $stored->saleDocumentCount,
            'stored_modifying_documents' => $stored->modifyingDocumentCount,
            'nav_receipt_id' => $submission->nav_receipt_id,
        ] + $this->currentFigures($current));

        return self::DRIFTED;
    }

    /**
     * @return array{current_hash: ?string, current_total_minor: int, current_sale_documents: int, current_modifying_documents: int}
     */
    private function currentFigures(?ReceiptDataReport $current): array
    {
        return [
            'current_hash' => $current?->hash(),
            'current_total_minor' => $current?->totalMinor ?? 0,
            'current_sale_documents' => $current?->saleDocumentCount ?? 0,
            'current_modifying_documents' => $current?->modifyingDocumentCount ?? 0,
        ];
    }

    private function transition(ReceiptSubmission $submission, ReceiptSubmissionStatus $from, ReceiptSubmissionStatus $to): bool
    {
        return ReceiptSubmission::query()
            ->whereKey($submission->id)
            ->where('status', $from->value)
            ->update(['status' => $to->value]) === 1;
    }

    private function recovered(ReceiptSubmission $submission): string
    {
        $this->auditor->record($submission->refresh(), 'correction_resolved', ['nav_receipt_id' => $submission->nav_receipt_id]);

        return self::RECOVERED;
    }
}
