<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Audit\AuditEntryPresenter;
use FountainTrade\Core\Contracts\Audit\AuditFilter;
use FountainTrade\Core\Contracts\Audit\AuditLogReader;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Http\Requests\AuditLogIndexRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class AuditLogController
{
    use ChoosesResponseFormat;

    private const int PER_PAGE = 25;

    public function __construct(
        private AuditLogReader $reader,
        private AuditEntryPresenter $presenter,
        private TenantTimezone $timezones,
    ) {}

    public function index(AuditLogIndexRequest $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.audit.view');

        $query = $request->validated();
        $action = isset($query['action']) ? (string) $query['action'] : null;
        $actor = isset($query['actor']) ? (int) $query['actor'] : null;
        $from = isset($query['from']) ? (string) $query['from'] : null;
        $to = isset($query['to']) ? (string) $query['to'] : null;
        $pageNumber = isset($query['page']) ? (int) $query['page'] : 1;

        $page = $this->reader->search(
            new AuditFilter($action, $actor, $this->startOfDay($from), $this->startOfDay($to)?->addDay()),
            $pageNumber,
            self::PER_PAGE,
        );

        $entries = $this->presenter->present($page->records);

        if ($this->wantsJson($request)) {
            return response()->json([
                'entries' => $entries,
                'page' => $page->page,
                'has_more' => $page->hasMore,
            ]);
        }

        return Inertia::render('core/AuditLog', [
            'entries' => $entries,
            'filters' => ['action' => $action, 'actor' => $actor, 'from' => $from, 'to' => $to],
            'page' => $page->page,
            'hasMore' => $page->hasMore,
            'perPage' => $page->perPage,
            'actions' => $this->reader->actions(),
            'members' => $this->presenter->members(),
            'retentionDays' => max(0, (int) config('core_audit.retention_days')),
        ]);
    }

    private function startOfDay(?string $date): ?CarbonImmutable
    {
        if ($date === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezones->current()) ?: null;
    }
}
