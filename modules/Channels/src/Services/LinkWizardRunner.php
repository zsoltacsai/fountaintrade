<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Catalog\Contracts\ProductIdLookup;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\RemoteProduct;
use FountainTrade\Channels\Models\LinkCandidate;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final readonly class LinkWizardRunner
{
    public const int PAGE_SIZE = 100;

    public const int MAX_CANDIDATES = 50_000;

    public const int MAX_NAME_LENGTH = 500;

    private const int MAX_RETRY_DELAY = 300;

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorSessions $sessions,
        private ProductCatalog $catalog,
        private ProductIdLookup $productIds,
        private TenantContext $tenantContext,
    ) {}

    public function processPage(int $runId): PageOutcome
    {
        $this->gate->assert(LinkWizard::FLAG);

        $run = SyncRun::query()->find($runId);

        if ($run === null || $run->status !== SyncRun::RUNNING) {
            return new PageOutcome(false);
        }

        try {
            $session = $this->sessions->open($run->connection_id, LinkWizard::READABLE);
            $page = $session->connector->listProducts($session->access, $run->cursor, self::PAGE_SIZE);
        } catch (ConnectorFailure $failure) {
            if ($failure->reason === ConnectorFailureReason::RateLimited) {
                return new PageOutcome(true, min($failure->retryAfterSeconds ?? 60, self::MAX_RETRY_DELAY));
            }

            $this->fail($run, $failure->reason->value);

            return new PageOutcome(false);
        } catch (InvalidChannelOperation) {
            $this->fail($run, 'connection_unavailable');

            return new PageOutcome(false);
        }

        $total = DB::transaction(function () use ($run, $page): int {
            $locked = SyncRun::query()->lockForUpdate()->find($run->id);

            if ($locked === null || $locked->status !== SyncRun::RUNNING) {
                return -1;
            }

            $this->store($locked, $page->items);
            $total = LinkCandidate::query()->where('run_id', $locked->id)->count();
            $locked->forceFill(['cursor' => $page->nextCursor, 'items_total' => $total])->save();

            return $total;
        });

        if ($total < 0) {
            return new PageOutcome(false);
        }

        if ($total > self::MAX_CANDIDATES) {
            $this->fail($run, 'too_many_products');

            return new PageOutcome(false);
        }

        if ($page->nextCursor !== null) {
            return new PageOutcome(true);
        }

        $this->finalize($run->id);

        return new PageOutcome(false);
    }

    /**
     * @param  list<RemoteProduct>  $items
     */
    private function store(SyncRun $run, array $items): void
    {
        if ($items === []) {
            return;
        }

        $externalIds = array_map(static fn (RemoteProduct $item): string => $item->externalId, $items);
        $linkedExternal = ProductLink::query()->where('connection_id', $run->connection_id)->whereIn('external_id', $externalIds)->pluck('external_id')->all();
        $tenantId = (int) $this->tenantContext->currentTenantId();
        $rows = [];
        $matches = [];

        foreach ($items as $item) {
            if (in_array($item->externalId, $linkedExternal, true)) {
                continue;
            }

            $sku = $item->sku === null || trim($item->sku) === '' ? null : trim($item->sku);
            $reason = match (true) {
                $sku === null => 'sku_missing',
                mb_strlen($sku) > LinkWriter::MAX_SKU_LENGTH => 'sku_too_long',
                mb_strlen($item->name) > self::MAX_NAME_LENGTH => 'name_too_long',
                default => null,
            };
            [$product, $by] = $reason !== null ? [null, null] : $this->match((string) $sku, $item->barcode);

            if ($product !== null) {
                $matches[$item->externalId] = $product->id;
            }

            $rows[] = [
                'tenant_id' => $tenantId,
                'run_id' => $run->id,
                'external_id' => $item->externalId,
                'external_parent_id' => $item->externalParentId,
                'external_sku' => $reason === 'sku_too_long' ? null : $sku,
                'name' => $reason === 'name_too_long' ? $item->externalId : $item->name,
                'bucket' => $reason !== null ? LinkCandidate::AMBIGUOUS : ($product === null ? LinkCandidate::SHOP_ONLY : LinkCandidate::MATCHED),
                'reason' => $reason,
                'matched_product_id' => $product?->id,
                'matched_by' => $by,
                'decision' => LinkCandidate::PENDING,
                'created_at' => now(),
            ];
        }

        if ($matches !== []) {
            $taken = ProductLink::query()->where('connection_id', $run->connection_id)->whereIn('product_id', array_values($matches))->pluck('product_id')->all();

            foreach ($rows as $index => $row) {
                if ($row['matched_product_id'] !== null && in_array($row['matched_product_id'], $taken, true)) {
                    $rows[$index]['bucket'] = LinkCandidate::AMBIGUOUS;
                    $rows[$index]['reason'] = 'product_taken';
                }
            }
        }

        if ($rows !== []) {
            LinkCandidate::query()->insertOrIgnore($rows);
        }
    }

    /**
     * @return array{0: ProductData|null, 1: string|null}
     */
    private function match(string $sku, ?string $barcode): array
    {
        $product = $this->catalog->findBySku($sku);

        if ($product !== null && $this->usable($product)) {
            return [$product, 'sku'];
        }

        $product = $barcode === null || trim($barcode) === '' ? null : $this->catalog->findByBarcode($barcode);

        return $product !== null && $this->usable($product) ? [$product, 'barcode'] : [null, null];
    }

    private function usable(ProductData $product): bool
    {
        return $product->active && ! $product->archived;
    }

    private function finalize(int $runId): void
    {
        DB::transaction(function () use ($runId): void {
            $run = SyncRun::query()->lockForUpdate()->find($runId);

            if ($run === null || $run->status !== SyncRun::RUNNING) {
                return;
            }

            DB::update(
                'UPDATE channels_link_candidates SET bucket = ? WHERE tenant_id = ? AND run_id = ? AND bucket <> ? AND external_sku IN (SELECT external_sku FROM (SELECT external_sku FROM channels_link_candidates WHERE tenant_id = ? AND run_id = ? AND external_sku IS NOT NULL GROUP BY external_sku HAVING COUNT(*) > 1) duplicates)',
                [LinkCandidate::AMBIGUOUS, $run->tenant_id, $run->id, LinkCandidate::AMBIGUOUS, $run->tenant_id, $run->id],
            );
            DB::update(
                'UPDATE channels_link_candidates SET bucket = ? WHERE tenant_id = ? AND run_id = ? AND bucket <> ? AND matched_product_id IN (SELECT matched_product_id FROM (SELECT matched_product_id FROM channels_link_candidates WHERE tenant_id = ? AND run_id = ? AND matched_product_id IS NOT NULL GROUP BY matched_product_id HAVING COUNT(*) > 1) duplicates)',
                [LinkCandidate::AMBIGUOUS, $run->tenant_id, $run->id, LinkCandidate::AMBIGUOUS, $run->tenant_id, $run->id],
            );

            $counts = LinkCandidate::query()->where('run_id', $run->id)->selectRaw('bucket, COUNT(*) as aggregate')->groupBy('bucket')->pluck('aggregate', 'bucket');

            $run->forceFill([
                'status' => SyncRun::READY,
                'finished_at' => now(),
                'cursor' => null,
                'items_ok' => (int) ($counts[LinkCandidate::MATCHED] ?? 0),
                'items_failed' => (int) ($counts[LinkCandidate::AMBIGUOUS] ?? 0),
                'summary' => [
                    LinkCandidate::MATCHED => (int) ($counts[LinkCandidate::MATCHED] ?? 0),
                    LinkCandidate::SHOP_ONLY => (int) ($counts[LinkCandidate::SHOP_ONLY] ?? 0),
                    LinkCandidate::AMBIGUOUS => (int) ($counts[LinkCandidate::AMBIGUOUS] ?? 0),
                    'vendolum_only' => $this->vendolumOnly($run->id, $run->connection_id),
                ],
            ])->save();
        });
    }

    private function vendolumOnly(int $runId, int $connectionId): int
    {
        $count = 0;

        foreach (array_chunk($this->productIds->idsMatching('', null, 20_000), 1000) as $chunk) {
            $used = LinkCandidate::query()->where('run_id', $runId)->whereIn('matched_product_id', $chunk)->pluck('matched_product_id')->all();
            $linked = ProductLink::query()->where('connection_id', $connectionId)->whereIn('product_id', $chunk)->pluck('product_id')->all();
            $open = array_values(array_diff($chunk, $used, $linked));
            $count += count(array_filter($this->catalog->findMany($open), $this->usable(...)));
        }

        return $count;
    }

    private function fail(SyncRun $run, string $code): void
    {
        DB::transaction(function () use ($run, $code): void {
            $locked = SyncRun::query()->lockForUpdate()->find($run->id);

            if ($locked === null || $locked->status !== SyncRun::RUNNING) {
                return;
            }

            LinkCandidate::query()->where('run_id', $locked->id)->delete();
            $locked->forceFill(['status' => SyncRun::FAILED, 'error_code' => $code, 'finished_at' => now(), 'cursor' => null])->save();
        });
    }
}
