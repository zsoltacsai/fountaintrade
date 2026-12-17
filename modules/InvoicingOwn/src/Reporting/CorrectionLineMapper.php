<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLine;
use FountainTrade\Invoicing\Contracts\Country\CorrectionLineOperation;
use FountainTrade\Invoicing\Contracts\Country\DocumentCorrection;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentDiff;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use JsonException;
use Throwable;

final readonly class CorrectionLineMapper
{
    /**
     * @throws UnreadableDocument
     */
    public function for(OwnDocument $document, OwnDocument $root): DocumentCorrection
    {
        try {
            return $this->map($document, $root);
        } catch (UnreadableDocument $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            throw new UnreadableDocument('The correction lines of the own document cannot be derived.', 0, $failure);
        }
    }

    /**
     * @throws UnreadableDocument|JsonException
     */
    private function map(OwnDocument $document, OwnDocument $root): DocumentCorrection
    {
        $index = $document->modification_index;

        if ($index === null || $document->original_document_id !== $root->id || $document->tenant_id !== $root->tenant_id) {
            throw new UnreadableDocument('The corrective document is not part of the chain of its original.');
        }

        $chain = OwnDocument::query()
            ->where('tenant_id', $root->tenant_id)
            ->where('original_document_id', $root->id)
            ->where('modification_index', '<=', $index)
            ->orderBy('modification_index')
            ->get();

        if ($chain->isEmpty() || $chain->last()->id !== $document->id) {
            throw new UnreadableDocument('The corrective document is not the latest of the loaded chain.');
        }

        $state = $this->rows($root);
        $references = $state === [] ? [] : range(1, count($state));
        $next = count($state) + 1;
        $emitted = [];

        foreach ($chain as $step) {
            $emitted = [];
            $after = $this->rows($step);

            if ($step->type === 'storno') {
                foreach ($after as $position => $row) {
                    $emitted[] = $this->entry($next++, $references[$position] ?? null, CorrectionLineOperation::Modify, $row, $this->negatedQuantity($row), $row);
                }

                break;
            }

            for ($position = 0, $count = max(count($state), count($after)); $position < $count; $position++) {
                $old = $state[$position] ?? null;
                $new = $after[$position] ?? null;

                if ($new === null) {
                    if ($old !== null) {
                        $emitted[] = $this->entry($next++, $references[$position] ?? null, CorrectionLineOperation::Modify, $old, $this->negatedQuantity($old), $this->negatedAmounts($old));
                        unset($references[$position]);
                    }

                    continue;
                }

                if ($old === null) {
                    $references[$position] = $next;
                    $emitted[] = $this->entry($next, $next, CorrectionLineOperation::Create, $new, (string) $new['quantity'], $new);
                    $next++;

                    continue;
                }

                if ($this->unchanged($old, $new)) {
                    continue;
                }

                if ($this->sameRate($old, $new)) {
                    $emitted[] = $this->entry($next++, $references[$position] ?? null, CorrectionLineOperation::Modify, $new, $this->quantityDelta((string) $old['quantity'], (string) $new['quantity']), $this->delta($old, $new));

                    continue;
                }

                $emitted[] = $this->entry($next++, $references[$position] ?? null, CorrectionLineOperation::Modify, $old, $this->negatedQuantity($old), $this->negatedAmounts($old));
                $references[$position] = $next;
                $emitted[] = $this->entry($next, $next, CorrectionLineOperation::Create, $new, (string) $new['quantity'], $new);
                $next++;
            }

            $state = $after;
        }

        return new DocumentCorrection($index, $emitted);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $amounts
     *
     * @throws UnreadableDocument
     */
    private function entry(int $number, ?int $reference, CorrectionLineOperation $operation, array $row, string $quantity, array $amounts): CorrectionLine
    {
        if ($reference === null) {
            throw new UnreadableDocument('A corrected line has no line of the original document to refer to.');
        }

        return new CorrectionLine($number, $reference, $operation, new InvoiceLineData(
            id: $number,
            description: (string) $row['description'],
            quantity: $quantity,
            unitPriceNet: (int) $row['unit_price_net'],
            vatRateBasisPoints: (int) $row['vat_rate_bp'],
            netTotal: (int) $amounts['net'],
            vatTotal: (int) $amounts['tax'],
            grossTotal: (int) $amounts['gross'],
            unit: ($row['unit'] ?? null) === null ? null : (string) $row['unit'],
            vatRateCode: ($row['vat_rate_code'] ?? null) === null ? null : (string) $row['vat_rate_code'],
            vatTreatment: VatTreatment::tryFrom((string) ($row['vat_treatment'] ?? '')) ?? VatTreatment::Unclassified,
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, int>
     */
    private function negatedAmounts(array $row): array
    {
        return ['net' => -(int) $row['net'], 'tax' => -(int) $row['tax'], 'gross' => -(int) $row['gross']];
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array<string, int>
     */
    private function delta(array $old, array $new): array
    {
        return [
            'net' => (int) $new['net'] - (int) $old['net'],
            'tax' => (int) $new['tax'] - (int) $old['tax'],
            'gross' => (int) $new['gross'] - (int) $old['gross'],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function negatedQuantity(array $row): string
    {
        $quantity = trim((string) $row['quantity']);

        return str_starts_with($quantity, '-') ? substr($quantity, 1) : '-'.$quantity;
    }

    private function quantityDelta(string $old, string $new): string
    {
        $old = str_replace(',', '.', trim($old));
        $new = str_replace(',', '.', trim($new));

        if (! is_numeric($old) || ! is_numeric($new)) {
            return $new;
        }

        $difference = bcsub($new, $old, 10);

        if (bccomp($difference, '0', 10) === 0) {
            return '0';
        }

        return str_contains($difference, '.') ? rtrim(rtrim($difference, '0'), '.') : $difference;
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function sameRate(array $old, array $new): bool
    {
        foreach (['vat_rate_bp', 'vat_rate_code', 'vat_treatment'] as $key) {
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function unchanged(array $old, array $new): bool
    {
        if (! $this->sameRate($old, $new)) {
            return false;
        }

        foreach (['description', 'unit', 'unit_price_net', 'net', 'tax', 'gross'] as $key) {
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                return false;
            }
        }

        return OwnDocumentDiff::sameQuantity($old['quantity'] ?? null, $new['quantity'] ?? null);
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws JsonException
     */
    private function rows(OwnDocument $document): array
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        /** @var list<array<string, mixed>> $lines */
        $lines = $payload['lines'];

        return $lines;
    }
}
