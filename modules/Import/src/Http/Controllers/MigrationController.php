<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Controllers;

use App\Models\User;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Services\MigrationOverview;
use FountainTrade\Import\Services\MigrationReport;
use FountainTrade\Import\Services\MigrationStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class MigrationController
{
    public function __construct(
        private MigrationOverview $overview,
        private MigrationReport $report,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('import.view');

        $steps = $this->overview->steps($this->user($request));

        $data = [
            'steps' => array_map($this->payload(...), $steps),
            'complete' => $this->overview->complete($steps),
            'canRun' => Gate::allows('import.run'),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($data);
        }

        return Inertia::render('import/Migration', $data);
    }

    public function report(Request $request): StreamedResponse
    {
        Gate::authorize('import.view');

        return $this->report->stream($this->overview->steps($this->user($request)));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MigrationStep $step): array
    {
        return [
            'target' => $step->target->key(),
            'label' => (string) __($step->target->module().'::import.target'),
            'state' => $step->state->value,
            'is_next' => $step->isNext,
            'waiting_for' => array_map(static fn ($target): string => (string) __($target->module().'::import.target'), $step->waitingFor),
            'last_run' => $step->lastRun === null ? null : $this->run($step->lastRun),
            'draft_run' => $step->draft === null ? null : ['id' => $step->draft->id, 'status' => $step->draft->status->value],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function run(ImportRun $run): array
    {
        return [
            'id' => $run->id,
            'status' => $run->status->value,
            'original_name' => $run->original_name,
            'finished_at' => $run->finished_at?->toIso8601String(),
            'rows' => [
                'total' => $run->rows_total,
                'created' => $run->rows_created,
                'updated' => $run->rows_updated,
                'unchanged' => $run->rows_unchanged,
                'skipped' => $run->rows_skipped,
                'profile_skipped' => $run->rows_profile_skipped,
                'failed' => $run->rows_failed,
                'warning' => $run->rows_warning,
                'reverted' => $run->rows_reverted,
            ],
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new HttpException(403);
        }

        return $user;
    }
}
