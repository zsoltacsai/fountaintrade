<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class PendingOwnPdfs
{
    /**
     * @return list<array{id: int, tenant_id: int}>
     */
    public function olderThan(int $seconds, int $limit, ?int $tenantId = null, ?int $documentId = null): array
    {
        $rows = $this->query($tenantId, $documentId)
            ->where('d.created_at', '<=', CarbonImmutable::now()->subSeconds($seconds))
            ->orderBy('d.id')
            ->limit($limit)
            ->get(['d.id', 'd.tenant_id']);

        return array_values($rows->map(static fn (object $row): array => ['id' => (int) $row->id, 'tenant_id' => (int) $row->tenant_id])->all());
    }

    public function count(): int
    {
        return $this->query(null, null)->count();
    }

    public function oldestAgeSeconds(): ?int
    {
        $oldest = $this->query(null, null)->min('d.created_at');

        return $oldest === null ? null : max(0, (int) CarbonImmutable::parse((string) $oldest)->diffInSeconds(CarbonImmutable::now(), true));
    }

    private function query(?int $tenantId, ?int $documentId): Builder
    {
        return DB::table('invoicing_own_documents as d')
            ->leftJoin('invoicing_own_document_files as f', 'f.document_id', '=', 'd.id')
            ->whereNull('f.id')
            ->when($tenantId !== null, static fn (Builder $query) => $query->where('d.tenant_id', $tenantId))
            ->when($documentId !== null, static fn (Builder $query) => $query->where('d.id', $documentId));
    }
}
