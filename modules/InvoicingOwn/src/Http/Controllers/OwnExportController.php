<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use App\Models\User;
use FountainTrade\InvoicingOwn\Exports\ExportRefused;
use FountainTrade\InvoicingOwn\Exports\OwnExports;
use FountainTrade\InvoicingOwn\Http\Requests\RequestOwnExportRequest;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class OwnExportController
{
    public function __construct(private OwnExports $exports) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $recent = $this->exports->recent($this->actor($request));
        } catch (ExportRefused $refused) {
            $this->fail($refused);
        }

        return response()->json([
            'data' => array_map(self::present(...), $recent),
            'meta' => ['include_private_buyer_data_default' => $this->exports->privateBuyerDataDefault()],
        ]);
    }

    public function store(RequestOwnExportRequest $request): JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $export = $this->exports->request(
                $actor,
                (string) $request->validated('type'),
                (string) $request->validated('range_kind'),
                (string) $request->validated('from'),
                (string) $request->validated('to'),
                $request->ip(),
                $request->userAgent(),
                $request->has('include_private_buyer_data') ? $request->boolean('include_private_buyer_data') : null,
            );
        } catch (ExportRefused $refused) {
            $this->fail($refused);
        }

        return response()->json(['data' => self::present($export)], 202);
    }

    public function show(Request $request, int $export): JsonResponse
    {
        try {
            $found = $this->exports->find($this->actor($request), $export);
        } catch (ExportRefused $refused) {
            $this->fail($refused);
        }

        return response()->json(['data' => self::present($found)]);
    }

    public function download(Request $request, int $export): StreamedResponse
    {
        try {
            $ready = $this->exports->readyFor($this->actor($request), $export, $request->ip(), $request->userAgent());
        } catch (ExportRefused $refused) {
            $this->fail($refused);
        }

        $disk = Storage::disk((string) config('invoicing-own.exports.disk'));
        abort_unless($ready->file_path !== null && $disk->exists($ready->file_path), 404);

        $name = ($ready->type === OwnExport::TYPE_TAX_AUDIT ? 'ellenorzesi-adatszolgaltatas-' : 'szamla-pdf-export-').$ready->id.'.zip';

        return $disk->download($ready->file_path, $name, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(OwnExport $export): array
    {
        return [
            'id' => $export->id,
            'type' => $export->type,
            'status' => $export->status,
            'range_kind' => $export->range_kind,
            'from' => $export->range_from,
            'to' => $export->range_to,
            'document_count' => $export->document_count,
            'failed_count' => $export->failed_count,
            'bytes' => $export->file_bytes,
            'sha256' => $export->file_sha256,
            'error_code' => $export->error_code,
            'include_private_buyer_data' => $export->include_private_buyer_data,
            'created_at' => $export->created_at->toIso8601String(),
            'completed_at' => $export->completed_at?->toIso8601String(),
            'expires_at' => $export->expires_at?->toIso8601String(),
            'downloadable' => $export->status === OwnExport::READY && $export->expires_at !== null && $export->expires_at->isFuture(),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function fail(ExportRefused $refused): never
    {
        abort_if(in_array($refused->reason, ['not_authorized', 'package_not_entitled'], true), 403);
        abort_if(in_array($refused->reason, ['not_found', 'feature_disabled'], true), 404);
        abort_if($refused->reason === 'expired', 410);
        abort_if($refused->reason === 'not_ready', 409);

        throw ValidationException::withMessages(['export' => match ($refused->reason) {
            'audit_not_supported' => __('invoicing-own::exports.errors.audit_not_supported'),
            'export_in_progress' => __('invoicing-own::exports.errors.export_in_progress'),
            'number_not_found' => __('invoicing-own::exports.errors.number_not_found'),
            'series_mismatch' => __('invoicing-own::exports.errors.series_mismatch'),
            default => __('invoicing-own::exports.errors.invalid_range'),
        }]);
    }
}
