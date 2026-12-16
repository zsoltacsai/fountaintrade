<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use JsonException;

final readonly class OwnCorrectionChain
{
    /**
     * @param  array<string, mixed>  $body
     *
     * @throws OwnIssueRefused
     */
    public function resolve(OwnCorrectionRequest $request, array $body, string $currencyCode, string $profileCountryCode): ResolvedCorrection
    {
        if ($request->type === InvoiceType::Normal) {
            throw OwnIssueRefused::because('invalid_invoice_state');
        }

        $original = OwnDocument::query()->where('invoice_id', $request->originalInvoiceId)->lockForUpdate()->first();

        if ($original === null) {
            throw OwnIssueRefused::because('original_document_not_found');
        }

        $root = $original->original_document_id === null
            ? $original
            : OwnDocument::query()->whereKey($original->original_document_id)->lockForUpdate()->first();

        if ($root === null || $root->original_document_id !== null) {
            throw OwnIssueRefused::because('original_document_not_found');
        }

        $derived = OwnDocument::query()->where('original_document_id', $root->id)->orderBy('modification_index')->lockForUpdate()->get();
        $head = $derived->last() ?? $root;

        if ($derived->contains(static fn (OwnDocument $document): bool => $document->type === 'storno')) {
            throw OwnIssueRefused::because($request->type === InvoiceType::Storno ? 'already_cancelled' : 'original_cancelled');
        }

        if ($original->id !== $head->id) {
            throw OwnIssueRefused::because('original_not_latest');
        }

        if ($head->profile_country_code !== $profileCountryCode) {
            throw OwnIssueRefused::because('profile_mismatch');
        }

        if ($head->currency_code !== $currencyCode) {
            throw OwnIssueRefused::because('currency_mismatch');
        }

        $before = $this->decode($head);
        $after = $this->normalize($body);

        if (! $this->same($before['seller'] ?? null, $after['seller'] ?? null)) {
            throw OwnIssueRefused::because('seller_mismatch');
        }

        $changes = null;

        if ($request->type === InvoiceType::Storno) {
            if (! $this->same($before['buyer'] ?? null, $after['buyer'] ?? null) || ! OwnDocumentDiff::negates($before, $after)) {
                throw OwnIssueRefused::because('storno_not_exact_negative');
            }
        } else {
            $changes = OwnDocumentDiff::between($before, $after);

            if (OwnDocumentDiff::isEmpty($changes)) {
                throw OwnIssueRefused::because('modification_without_change');
            }
        }

        $index = ($head->modification_index ?? 0) + 1;

        return new ResolvedCorrection($request->type->value, $root->id, $index, [
            'kind' => $request->type->value,
            'modification_index' => $index,
            'original' => $this->reference($root),
            'previous' => $head->id === $root->id ? null : $this->reference($head),
            'changes' => $changes,
        ]);
    }

    private function same(mixed $first, mixed $second): bool
    {
        return CanonicalJson::encode(['value' => $first]) === CanonicalJson::encode(['value' => $second]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(OwnDocument $document): array
    {
        try {
            $decoded = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw OwnIssueRefused::because('original_payload_invalid');
        }

        if (! is_array($decoded) || ! hash_equals($document->payload_sha256, CanonicalJson::hash($document->payload))) {
            throw OwnIssueRefused::because('original_payload_invalid');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function normalize(array $body): array
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode(json_encode($body, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array{document_number: string, invoice_date: string, type: string}
     */
    private function reference(OwnDocument $document): array
    {
        return [
            'document_number' => $document->document_number,
            'invoice_date' => $document->invoice_date->toDateString(),
            'type' => $document->type,
        ];
    }
}
