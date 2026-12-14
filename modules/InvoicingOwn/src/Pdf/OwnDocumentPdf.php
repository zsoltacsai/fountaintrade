<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\InvoicingOwn\Documents\CanonicalJson;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;
use Throwable;

final readonly class OwnDocumentPdf
{
    public function __construct(
        private PdfRenderer $renderer,
        private DocumentHtml $html,
        private InvoicePdfStore $store,
        private OwnPdfStaging $staging,
        private AuditLog $audit,
    ) {}

    public function attempt(OwnDocument $document): PdfCompletion
    {
        try {
            return $this->complete($document->id);
        } catch (Throwable $failure) {
            Log::error('invoicing-own.pdf.completion_failed', ['document_id' => $document->id, 'tenant_id' => $document->tenant_id, 'exception' => $failure::class]);

            return PdfCompletion::Failed;
        }
    }

    public function complete(int $documentId, bool $approveRendererChange = false, ?int $approvedBy = null, ?string $reason = null): PdfCompletion
    {
        $staged = null;

        $completion = DB::transaction(function () use ($documentId, $approveRendererChange, $approvedBy, $reason, &$staged): PdfCompletion {
            $document = OwnDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();

            if (OwnDocumentFile::query()->where('document_id', $document->id)->lockForUpdate()->exists()) {
                return PdfCompletion::AlreadyStored;
            }

            if (! hash_equals($document->payload_sha256, CanonicalJson::hash($document->payload))) {
                $this->alert('invoicing-own.pdf.payload_mismatch', $document, []);

                return PdfCompletion::PayloadMismatch;
            }

            $rendererChanged = $document->renderer !== $this->renderer->name() || $document->renderer_version !== $this->renderer->version();

            if ($rendererChanged && ! $approveRendererChange) {
                $this->alert('invoicing-own.pdf.renderer_mismatch', $document, [
                    'recorded' => $document->renderer.' '.$document->renderer_version,
                    'running' => $this->renderer->name().' '.$this->renderer->version(),
                ]);

                return PdfCompletion::RendererMismatch;
            }

            if ($rendererChanged) {
                $this->record('invoicing-own.pdf.renderer_change_approved', $document, [
                    'recorded' => $document->renderer.' '.$document->renderer_version,
                    'running' => $this->renderer->name().' '.$this->renderer->version(),
                    'reason' => $reason,
                ], $approvedBy);
            }

            $bytes = $this->staging->read($document, $this->renderer->name(), $this->renderer->version());

            if ($bytes === null) {
                $payload = $this->payload($document);
                $bytes = $this->renderer->render(new PdfRenderRequest(
                    $this->html->render($payload, false),
                    $this->html->title($payload, false),
                    $document->issued_at,
                    $this->html->pageLabel($payload),
                ));
                $this->staging->write($document, $this->renderer->name(), $this->renderer->version(), $bytes);
            }

            $digest = hash('sha256', $bytes);
            $stored = $this->store->store($document->invoice_id, $bytes);

            if ($stored->sha256 !== $digest) {
                throw new RuntimeException('The archived own invoice PDF differs from the rendered one.');
            }

            $archived = $this->store->contents($document->invoice_id);

            if ($archived === null || ! hash_equals($digest, hash('sha256', $archived))) {
                Log::critical('invoicing-own.pdf.archive_digest_mismatch', ['document_id' => $document->id, 'tenant_id' => $document->tenant_id]);

                throw new RuntimeException('The archived own invoice PDF could not be read back with the rendered digest.');
            }

            OwnDocumentFile::query()->create([
                'document_id' => $document->id,
                'sha256' => $digest,
                'sha3_512' => hash('sha3-512', $bytes),
                'bytes' => strlen($bytes),
                'rendered_at' => now(),
                'renderer' => $this->renderer->name(),
                'renderer_version' => $this->renderer->version(),
            ]);

            $staged = $document;

            return PdfCompletion::Stored;
        }, attempts: 3);

        if ($staged !== null && DB::transactionLevel() === 0) {
            $this->staging->discard($staged, $this->renderer->name(), $this->renderer->version());
        }

        return $completion;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(OwnDocument $document): array
    {
        try {
            $decoded = json_decode($document->payload, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The own document payload is not valid JSON.', 0, $exception);
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The own document payload is not an object.');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function alert(string $action, OwnDocument $document, array $context): void
    {
        Log::critical($action, ['document_id' => $document->id, 'tenant_id' => $document->tenant_id, ...$context]);
        $this->record($action, $document, $context, null);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, OwnDocument $document, array $context, ?int $actorId): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $document->tenant_id,
            actorId: $actorId,
            subjectType: 'invoicing_own_document',
            subjectId: $document->id,
            context: ['document_number' => $document->document_number, ...$context],
            occurredAt: now()->toImmutable(),
        ));
    }
}
