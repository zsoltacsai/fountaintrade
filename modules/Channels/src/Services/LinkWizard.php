<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Events\ProductLinksChanged;
use FountainTrade\Channels\Jobs\ProcessLinkWizardPage;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\LinkCandidate;
use FountainTrade\Channels\Models\SyncRun;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class LinkWizard
{
    public const string FLAG = 'channels.connections';

    public const string VIEW = 'channels.connections.view';

    public const string MANAGE = 'channels.links.manage';

    public const int MAX_SELECTION = 1000;

    public const int MAX_PER_PAGE = 100;

    public const array BUCKETS = [LinkCandidate::MATCHED, LinkCandidate::SHOP_ONLY, LinkCandidate::AMBIGUOUS];

    private const int CHUNK = 200;

    private const int STALE_MINUTES = 30;

    private const int KEEP_READY_DAYS = 7;

    public const array READABLE = [ConnectionStatus::Paired, ConnectionStatus::Active, ConnectionStatus::Degraded, ConnectionStatus::Paused];

    public function __construct(
        private ChannelsGate $gate,
        private ProductCatalog $catalog,
        private LinkWriter $writer,
        private TenantContext $tenantContext,
    ) {}

    public function start(int $connectionId): WizardRun
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        $run = DB::transaction(function () use ($connectionId): SyncRun {
            $connection = Connection::query()->lockForUpdate()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

            if (! in_array($connection->status, self::READABLE, true)) {
                throw InvalidChannelOperation::because('invalid_transition');
            }

            $this->retire($connectionId);

            return SyncRun::query()->create([
                'connection_id' => $connectionId,
                'stream' => SyncRun::STREAM_LINK,
                'trigger' => 'manual',
                'status' => SyncRun::RUNNING,
                'started_at' => now(),
                'created_by' => $this->actor(),
            ]);
        });

        $this->dispatch($run);

        return WizardRun::of($run);
    }

    public function resume(int $runId): WizardRun
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);
        $run = $this->run($runId);

        if ($run->status !== SyncRun::RUNNING) {
            throw InvalidChannelOperation::because('run_not_ready');
        }

        $this->dispatch($run);

        return WizardRun::of($run);
    }

    public function status(int $runId): WizardRun
    {
        $this->gate->authorize(self::FLAG, self::VIEW);

        return WizardRun::of($this->run($runId));
    }

    public function latest(int $connectionId): ?WizardRun
    {
        $this->gate->authorize(self::FLAG, self::VIEW);

        $run = SyncRun::query()->where('connection_id', $connectionId)->where('stream', SyncRun::STREAM_LINK)->orderByDesc('id')->first();

        return $run === null ? null : WizardRun::of($run);
    }

    public function cancel(int $runId): WizardRun
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        return DB::transaction(function () use ($runId): WizardRun {
            $run = $this->lockedRun($runId);

            if (! in_array($run->status, [SyncRun::RUNNING, SyncRun::READY], true)) {
                return WizardRun::of($run);
            }

            $this->discard($run, SyncRun::CANCELLED);

            return WizardRun::of($run);
        });
    }

    public function close(int $runId): WizardRun
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        return DB::transaction(function () use ($runId): WizardRun {
            $run = $this->lockedRun($runId);

            if ($run->status === SyncRun::CLOSED) {
                return WizardRun::of($run);
            }

            if ($run->status !== SyncRun::READY) {
                throw InvalidChannelOperation::because('run_not_ready');
            }

            $this->discard($run, SyncRun::CLOSED);

            return WizardRun::of($run);
        });
    }

    public function candidates(int $runId, string $bucket, int $page, int $perPage): CandidatePage
    {
        $this->gate->authorize(self::FLAG, self::VIEW);
        $this->run($runId);

        if (! in_array($bucket, self::BUCKETS, true)) {
            throw InvalidChannelOperation::because('invalid_filter');
        }

        $perPage = max(1, min($perPage, self::MAX_PER_PAGE));
        $page = max(1, $page);
        $paginator = LinkCandidate::query()->where('run_id', $runId)->where('bucket', $bucket)->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
        $candidates = $paginator->items();
        $products = $this->catalog->findMany(array_values(array_filter(array_map(static fn (LinkCandidate $candidate): ?int => $candidate->matched_product_id, $candidates))));

        return new CandidatePage(
            rows: array_values(array_map(static fn (LinkCandidate $candidate): CandidateRow => new CandidateRow(
                id: $candidate->id,
                externalId: $candidate->external_id,
                externalParentId: $candidate->external_parent_id,
                externalSku: $candidate->external_sku,
                name: $candidate->name,
                bucket: $candidate->bucket,
                decision: $candidate->decision,
                matchedProductId: $candidate->matched_product_id,
                matchedProductSku: $candidate->matched_product_id === null ? null : ($products[$candidate->matched_product_id] ?? null)?->sku,
                matchedProductName: $candidate->matched_product_id === null ? null : ($products[$candidate->matched_product_id] ?? null)?->name,
                matchedBy: $candidate->matched_by,
                reason: $candidate->reason,
            ), $candidates)),
            total: $paginator->total(),
            page: $page,
            perPage: $perPage,
        );
    }

    /**
     * @param  list<int>|null  $candidateIds
     */
    public function approve(int $runId, ?array $candidateIds): ApprovalResult
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);

        if ($candidateIds !== null && (count($candidateIds) > self::MAX_SELECTION || $candidateIds === [])) {
            throw InvalidChannelOperation::because('invalid_selection');
        }

        $run = $this->run($runId);

        if ($run->status !== SyncRun::READY) {
            throw InvalidChannelOperation::because('run_not_ready');
        }

        $linked = 0;
        $conflicts = 0;
        $afterId = 0;

        do {
            $chunk = LinkCandidate::query()
                ->where('run_id', $runId)
                ->where('bucket', LinkCandidate::MATCHED)
                ->where('decision', LinkCandidate::PENDING)
                ->where('id', '>', $afterId)
                ->when($candidateIds !== null, static fn ($query) => $query->whereIn('id', $candidateIds))
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();

            DB::transaction(function () use ($chunk, $run, &$linked, &$conflicts): void {
                foreach ($chunk as $candidate) {
                    if ($candidate->matched_product_id !== null && $this->attach($run->connection_id, $candidate, $candidate->matched_product_id, $candidate->matched_by ?? 'sku')) {
                        $linked++;
                    } else {
                        $conflicts++;
                    }
                }
            });

            $last = $chunk->last();
            $afterId = $last === null ? $afterId : (int) $last->id;
        } while ($chunk->count() === self::CHUNK);

        if ($linked > 0) {
            $this->announce($run->connection_id, 'approved', $linked, null);
        }

        return new ApprovalResult($linked, $conflicts);
    }

    public function link(int $runId, int $candidateId, int $productId): void
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);
        $run = $this->run($runId);

        if ($run->status !== SyncRun::READY) {
            throw InvalidChannelOperation::because('run_not_ready');
        }

        $product = $this->catalog->find($productId);

        if ($product === null || $product->archived || ! $product->active) {
            throw InvalidChannelOperation::because('product_not_found');
        }

        DB::transaction(function () use ($run, $candidateId, $productId): void {
            $candidate = LinkCandidate::query()->lockForUpdate()->where('run_id', $run->id)->find($candidateId) ?? throw InvalidChannelOperation::because('candidate_not_found');

            if ($candidate->decision !== LinkCandidate::PENDING || $candidate->bucket === LinkCandidate::MATCHED) {
                throw InvalidChannelOperation::because('invalid_transition');
            }

            if (! $this->attach($run->connection_id, $candidate, $productId, 'manual')) {
                throw InvalidChannelOperation::because('link_conflict');
            }
        });

        $this->announce($run->connection_id, 'linked', 1, $productId);
    }

    public function dismiss(int $runId, int $candidateId): void
    {
        $this->gate->authorize(self::FLAG, self::MANAGE);
        $run = $this->run($runId);

        if ($run->status !== SyncRun::READY) {
            throw InvalidChannelOperation::because('run_not_ready');
        }

        $updated = LinkCandidate::query()->where('run_id', $runId)->whereKey($candidateId)->where('decision', LinkCandidate::PENDING)->update(['decision' => LinkCandidate::DISMISSED]);

        if ($updated === 0) {
            throw InvalidChannelOperation::because('candidate_not_found');
        }
    }

    private function attach(int $connectionId, LinkCandidate $candidate, int $productId, string $matchedBy): bool
    {
        if (! $this->writer->insert($connectionId, $productId, $candidate->external_id, $candidate->external_parent_id, $candidate->external_sku, LinkStatus::Linked, $matchedBy, $this->actor())) {
            return false;
        }

        $candidate->forceFill(['decision' => LinkCandidate::LINKED])->save();

        return true;
    }

    private function retire(int $connectionId): void
    {
        $runs = SyncRun::query()->where('connection_id', $connectionId)->where('stream', SyncRun::STREAM_LINK)->whereIn('status', [SyncRun::RUNNING, SyncRun::READY])->lockForUpdate()->get();

        foreach ($runs as $existing) {
            $fresh = $existing->updated_at !== null && $existing->updated_at->greaterThan(now()->subMinutes(self::STALE_MINUTES));

            if ($existing->status === SyncRun::RUNNING && $fresh) {
                throw InvalidChannelOperation::because('wizard_running');
            }

            $this->discard($existing, $existing->status === SyncRun::RUNNING ? SyncRun::CANCELLED : SyncRun::CLOSED);
        }

        $expired = SyncRun::query()->where('connection_id', $connectionId)->where('stream', SyncRun::STREAM_LINK)->where('status', SyncRun::READY)->where('updated_at', '<', now()->subDays(self::KEEP_READY_DAYS))->get();

        foreach ($expired as $old) {
            $this->discard($old, SyncRun::CLOSED);
        }
    }

    private function discard(SyncRun $run, string $status): void
    {
        LinkCandidate::query()->where('run_id', $run->id)->delete();
        $run->forceFill(['status' => $status, 'finished_at' => now(), 'cursor' => null])->save();
    }

    private function dispatch(SyncRun $run): void
    {
        ProcessLinkWizardPage::dispatch((int) $this->tenantContext->currentTenantId(), $run->id)->afterCommit();
    }

    private function run(int $runId): SyncRun
    {
        return SyncRun::query()->where('stream', SyncRun::STREAM_LINK)->find($runId) ?? throw InvalidChannelOperation::because('run_not_found');
    }

    private function lockedRun(int $runId): SyncRun
    {
        return SyncRun::query()->where('stream', SyncRun::STREAM_LINK)->lockForUpdate()->find($runId) ?? throw InvalidChannelOperation::because('run_not_found');
    }

    private function actor(): ?int
    {
        return Auth::id() === null ? null : (int) Auth::id();
    }

    private function announce(int $connectionId, string $action, int $count, ?int $productId): void
    {
        event(new ProductLinksChanged(
            tenantId: (int) $this->tenantContext->currentTenantId(),
            connectionId: $connectionId,
            action: $action,
            count: $count,
            productId: $productId,
            actorId: $this->actor(),
            occurredAt: now()->toImmutable(),
        ));
    }
}
