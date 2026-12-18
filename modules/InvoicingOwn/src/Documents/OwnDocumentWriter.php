<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Numbering\OwnNumberFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final readonly class OwnDocumentWriter
{
    public const int MAX_PAYLOAD_BYTES = 2_097_152;

    public function __construct(private OwnCorrectionChain $chain) {}

    /**
     * @throws OwnIssueRefused
     */
    public function write(OwnDocumentInput $input): OwnDocument
    {
        return DB::transaction(function () use ($input): OwnDocument {
            $series = OwnSeries::query()->whereNull('closed_at')->orderBy('id')->lockForUpdate()->first();

            $existing = OwnDocument::query()->where('operation_key', $input->operationKey)->first();

            if ($existing !== null) {
                if ($existing->invoice_id !== $input->invoiceId) {
                    throw OwnIssueRefused::because('operation_key_conflict');
                }

                return $existing;
            }

            if (OwnDocument::query()->where('invoice_id', $input->invoiceId)->exists()) {
                throw OwnIssueRefused::because('invoice_already_documented');
            }

            if ($series === null) {
                throw OwnIssueRefused::because('no_open_series');
            }

            $correction = null;

            if ($input->correction !== null) {
                if (! $input->numbering->sharedSeriesForAllTypes) {
                    throw OwnIssueRefused::because('separate_series_required');
                }

                $correction = $this->chain->resolve($input->correction, $input->body, $input->currencyCode, $input->profileCountryCode);
            }

            $year = (int) $input->issueDate->format('Y');

            if ($series->year !== null && $series->year !== $year) {
                $this->refuseSequence('series_year_mismatch', $series);
            }

            if ($series->last_issued_date !== null && $input->issueDate->toDateString() < $series->last_issued_date->toDateString()) {
                $this->refuseSequence('issue_date_before_last_issued', $series);
            }

            if ($series->next_sequence > OwnNumberFormat::largestSequence($series->sequence_width)) {
                $this->refuseSequence('series_exhausted', $series);
            }

            $sequence = $series->next_sequence;
            $number = OwnNumberFormat::render($series->pattern, $series->prefix, $series->year, $sequence, $series->sequence_width);

            if (! $input->numbering->accepts($number)) {
                $this->refuseSequence('number_rejected_by_profile', $series);
            }

            $payload = CanonicalJson::encode([...$input->body, ...($correction === null ? [] : ['correction' => $correction->block]), 'document' => [
                'number' => $number,
                'series_prefix' => $series->prefix,
                'sequence' => $sequence,
                'issued_at' => $input->issuedAt->utc()->format('Y-m-d\TH:i:s\Z'),
                'invoice_date' => $input->issueDate->toDateString(),
            ]]);

            if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
                throw OwnIssueRefused::because('payload_too_large');
            }

            $document = OwnDocument::query()->create([
                'invoice_id' => $input->invoiceId,
                'series_id' => $series->id,
                'sequence_number' => $sequence,
                'document_number' => $number,
                'operation_key' => $input->operationKey,
                'type' => $correction->type ?? 'normal',
                'original_document_id' => $correction?->originalDocumentId,
                'modification_index' => $correction?->modificationIndex,
                'profile_country_code' => $input->profileCountryCode,
                'profile_version' => $input->profileVersion,
                'template_version' => $input->templateVersion,
                'renderer' => $input->renderer,
                'renderer_version' => $input->rendererVersion,
                'appearance' => $input->appearance,
                'issued_at' => $input->issuedAt,
                'invoice_date' => $input->issueDate->toDateString(),
                'fulfillment_date' => $input->fulfillmentDate?->toDateString(),
                'due_date' => $input->dueDate?->toDateString(),
                'currency_code' => $input->currencyCode,
                'net_total' => $input->netTotal,
                'tax_total' => $input->taxTotal,
                'gross_total' => $input->grossTotal,
                'payload' => $payload,
                'payload_sha256' => CanonicalJson::hash($payload),
            ]);

            $series->forceFill(['next_sequence' => $sequence + 1, 'last_issued_date' => $input->issueDate->toDateString()])->save();

            return $document;
        });
    }

    /**
     * @throws OwnIssueRefused
     */
    private function refuseSequence(string $reason, OwnSeries $series): never
    {
        Log::error('invoicing-own.issue.sequence_guard', ['tenant_id' => $series->tenant_id, 'series_id' => $series->id, 'reason' => $reason]);

        throw OwnIssueRefused::because($reason);
    }
}
