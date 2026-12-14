<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Http\Requests\ApproveCandidatesRequest;
use FountainTrade\Channels\Http\Requests\ProductIdRequest;
use FountainTrade\Channels\Models\LinkCandidate;
use FountainTrade\Channels\Services\CandidateRow;
use FountainTrade\Channels\Services\Connections;
use FountainTrade\Channels\Services\LinkWizard;
use FountainTrade\Channels\Services\WizardRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class WizardController
{
    private const array OUTCOMES = [
        'started' => 'channels::channels.wizard.outcome.started',
        'resumed' => 'channels::channels.wizard.outcome.resumed',
        'cancelled' => 'channels::channels.wizard.outcome.cancelled',
        'closed' => 'channels::channels.wizard.outcome.closed',
        'approved' => 'channels::channels.wizard.outcome.approved',
        'linked' => 'channels::channels.wizard.outcome.linked',
        'dismissed' => 'channels::channels.wizard.outcome.dismissed',
    ];

    public function __construct(private LinkWizard $wizard, private Connections $connections) {}

    public function show(Request $request, int $connection): InertiaResponse|JsonResponse
    {
        $detail = $this->connections->get($connection);
        $run = $this->wizard->latest($connection);
        $bucket = $request->string('bucket', LinkCandidate::MATCHED)->toString();
        $page = $run !== null && $run->status === 'ready'
            ? $this->wizard->candidates($run->id, $bucket, $request->integer('page', 1), $request->integer('per_page', 25))
            : null;

        $total = 0;
        $current = 1;
        $perPage = 25;

        if ($page !== null) {
            $total = $page->total;
            $current = $page->page;
            $perPage = $page->perPage;
        }

        $payload = [
            'connection' => ['id' => $detail->id, 'name' => $detail->name],
            'run' => $run === null ? null : $this->run($run),
            'bucket' => $bucket,
            'candidates' => $page === null ? [] : array_map(static fn (CandidateRow $row): array => [
                'id' => $row->id,
                'external_id' => $row->externalId,
                'external_sku' => $row->externalSku,
                'name' => $row->name,
                'decision' => $row->decision,
                'matched_product_id' => $row->matchedProductId,
                'matched_product_sku' => $row->matchedProductSku,
                'matched_product_name' => $row->matchedProductName,
                'matched_by' => $row->matchedBy,
                'reason' => $row->reason,
            ], $page->rows),
            'total' => $total,
            'page' => $current,
            'per_page' => $perPage,
            'can_manage' => Gate::allows(LinkWizard::MANAGE),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/links/Wizard', $payload);
    }

    public function start(Request $request, int $connection): RedirectResponse|JsonResponse
    {
        return $this->done($request, $connection, 'started', ['run' => $this->run($this->wizard->start($connection))], 202);
    }

    public function resume(Request $request, int $connection, int $run): RedirectResponse|JsonResponse
    {
        return $this->done($request, $connection, 'resumed', ['run' => $this->run($this->wizard->resume($run))], 202);
    }

    public function cancel(Request $request, int $connection, int $run): RedirectResponse|JsonResponse
    {
        return $this->done($request, $connection, 'cancelled', ['run' => $this->run($this->wizard->cancel($run))]);
    }

    public function close(Request $request, int $connection, int $run): RedirectResponse|JsonResponse
    {
        return $this->done($request, $connection, 'closed', ['run' => $this->run($this->wizard->close($run))]);
    }

    public function approve(ApproveCandidatesRequest $request, int $connection, int $run): RedirectResponse|JsonResponse
    {
        /** @var list<int>|null $ids */
        $ids = $request->has('candidate_ids') ? array_map('intval', $request->array('candidate_ids')) : null;
        $result = $this->wizard->approve($run, $ids);

        return $this->done($request, $connection, 'approved', ['linked' => $result->linked, 'conflicts' => $result->conflicts]);
    }

    public function link(ProductIdRequest $request, int $connection, int $run, int $candidate): RedirectResponse|JsonResponse
    {
        $this->wizard->link($run, $candidate, $request->integer('product_id'));

        return $this->done($request, $connection, 'linked');
    }

    public function dismiss(Request $request, int $connection, int $run, int $candidate): RedirectResponse|JsonResponse
    {
        $this->wizard->dismiss($run, $candidate);

        return $this->done($request, $connection, 'dismissed');
    }

    /**
     * @return array<string, mixed>
     */
    private function run(WizardRun $run): array
    {
        return [
            'id' => $run->id,
            'status' => $run->status,
            'items_total' => $run->itemsTotal,
            'summary' => $run->summary,
            'error_code' => $run->errorCode,
            'started_at' => $run->startedAt?->toIso8601String(),
            'finished_at' => $run->finishedAt?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function done(Request $request, int $connection, string $outcome, array $data = [], int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['status' => $outcome] + $data, $status)->header('Cache-Control', 'no-store');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(self::OUTCOMES[$outcome])]);

        return redirect()->route('channels.wizard.show', $connection);
    }
}
