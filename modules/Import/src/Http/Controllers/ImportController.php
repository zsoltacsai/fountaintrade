<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Import\Http\Requests\StoreImportRunRequest;
use FountainTrade\Import\Http\Requests\UpdateImportMappingRequest;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportRunChange;
use FountainTrade\Import\Models\ImportRunRow;
use FountainTrade\Import\Models\ImportTemplate;
use FountainTrade\Import\Profiles\ImportProfile;
use FountainTrade\Import\Profiles\ProfileAdvice;
use FountainTrade\Import\Profiles\ProfileAdvisor;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Profiles\ProfileRuntime;
use FountainTrade\Import\Services\ColumnMapper;
use FountainTrade\Import\Services\ErrorReport;
use FountainTrade\Import\Services\ImportUploader;
use FountainTrade\Import\Services\PreviewReader;
use FountainTrade\Import\Services\RunWorkflow;
use FountainTrade\Import\Services\TargetAccess;
use FountainTrade\Import\Services\TargetRegistry;
use FountainTrade\Import\Services\TemplateStore;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Support\ImportStatus;
use FountainTrade\Import\Support\IssueMessages;
use FountainTrade\Import\Support\IssueSentences;
use FountainTrade\Import\Support\TargetLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class ImportController
{
    private const array DELIMITERS = ['semicolon' => ';', 'comma' => ',', 'tab' => "\t"];

    public function __construct(
        private TargetAccess $access,
        private TargetRegistry $registry,
        private ImportUploader $uploader,
        private PreviewReader $previews,
        private ColumnMapper $mapper,
        private ProfileAdvisor $advisor,
        private ProfileRepository $profiles,
        private RunWorkflow $workflow,
        private ErrorReport $report,
        private TenantContext $tenants,
        private FeatureFlags $features,
        private TemplateStore $templates,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('import.view');

        $user = $this->user($request);
        $targets = array_map(fn (ImportTarget $target): array => [
            'key' => $target->key(),
            'label' => $this->targetLabel($target),
            'fields' => array_map(fn (ImportField $field): array => ['key' => $field->key, 'label' => __($field->labelKey), 'required' => $field->required, 'is_key' => $field->isKey], $target->fields()),
            'profiles' => array_map($this->profileSummary(...), array_values(array_filter($this->profiles->all(), static fn (ImportProfile $profile): bool => isset($profile->targets[$target->key()])))),
        ], $this->access->visibleTo($user));

        $runs = ImportRun::query()->orderByDesc('id')->limit(50)->get()
            ->map(fn (ImportRun $run): array => $this->summary($run))
            ->values()
            ->all();

        $data = ['runs' => $runs, 'targets' => $targets, 'limits' => $this->limits()];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($data);
        }

        $requested = $request->query('target');

        return Inertia::render('import/Index', [
            ...$data,
            'canRun' => Gate::allows('import.run'),
            'initialTarget' => is_string($requested) && in_array($requested, array_column($targets, 'key'), true) ? $requested : null,
        ]);
    }

    public function store(StoreImportRunRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('import.run');

        $user = $this->user($request);
        $target = $this->access->authorize((string) $request->input('target'), $user);
        $file = $request->file('file');

        if ($file === null || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => [$this->message('upload_failed')]]);
        }

        try {
            $run = $this->uploader->store($file, $target, $user, $this->tenantId(), $request->input('profile') === null ? null : (string) $request->input('profile'));
        } catch (ImportRunException $exception) {
            throw $this->invalid($exception, 'file');
        }

        $previous = $this->previousRun($run);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['run' => $this->summary($run), 'previous_run' => $previous], 201);
        }

        return redirect()->route('import.runs.show', ['run' => $run->id]);
    }

    public function show(Request $request, ImportRun $run): InertiaResponse|JsonResponse
    {
        Gate::authorize('import.view');

        $target = $this->registry->find($run->target) ?? throw new HttpException(404);
        $manage = Gate::allows('import.run') && $this->canManage($target, $this->user($request));

        $data = [
            'run' => [...$this->summary($run), 'mapping' => $run->mapping, 'options' => $run->options, 'encoding' => $run->encoding, 'delimiter' => $run->delimiter, 'format' => $run->format, 'sheet' => $run->sheet, 'sheets' => $run->sheets, 'profile' => $run->profile, 'profile_name' => $this->profileName($run->profile), 'header_row' => $run->header_row, 'file_issues' => $run->file_issues, 'validated' => $run->validated_hash !== null && $run->validated_hash === $run->mapping_hash],
            'previous_run' => $this->previousRun($run),
            'fields' => array_map(fn (ImportField $field): array => ['key' => $field->key, 'label' => __($field->labelKey), 'required' => $field->required, 'is_key' => $field->isKey], $target->fields()),
            'target_options' => $this->optionPayload($target->options()),
            'problems' => $this->problems($request, $run, $target),
            'can' => ['manage' => $manage],
            'revert' => $this->revertPayload($run, $target, $manage),
        ];

        if ($manage && $run->status->isEditable() && $run->hasFile()) {
            $delimiter = self::DELIMITERS[(string) $request->query('delimiter')] ?? null;
            $headerRow = $request->query('header_row');
            $sheet = $request->query('sheet');
            $sample = $this->previews->sample($run, is_string($request->query('encoding')) ? $request->query('encoding') : null, $delimiter, is_string($sheet) ? $sheet : null);
            $advice = $this->advisor->advise($run, $sample['top'], $request->query->has('profile') ? (string) $request->query('profile') : null);
            $explicitHeaderRow = is_numeric($headerRow) && (int) $headerRow >= 1 && (int) $headerRow <= 20 ? (int) $headerRow : null;
            $preview = $this->previews->slice($sample, $explicitHeaderRow ?? $advice->selectedMatch->headerRow ?? $run->header_row);
            $data['preview'] = $preview;
            $fresh = $run->mapping === null || $preview['sheet'] !== $run->sheet || $advice->selected?->key !== $run->profile;
            $data['suggested_mapping'] = ($fresh ? null : $run->mapping) ?? $this->mapper->suggest($target->fields(), $preview['headers']);
            $data['profiles'] = $this->profilePayload($advice, $preview['headers']);

            $data['templates'] = array_map(ImportTemplateController::payload(...), $this->templates->forTarget($target->key()));
            $template = $advice->selected === null ? $this->chosenTemplate($request, $target) : null;
            $data['applied_template'] = $template?->id;

            if ($template !== null) {
                $data['suggested_mapping'] = $this->templates->resolveMapping($template, $preview['headers']);
                $data['suggested_options'] = $this->templates->applicableOptions($template, $target);
            }

            if ($advice->selected !== null) {
                $data['target_options'] = $this->optionPayload([...$target->options(), ...$advice->selected->options]);

                if ($fresh) {
                    $runtime = ProfileRuntime::make($advice->selected, $target->key(), $preview['headers'], []);
                    $data['suggested_mapping'] = $runtime->mapping();
                    $data['suggested_options'] = [...$advice->selected->defaultOptions(), ...$runtime->targetOptions()];
                }
            }
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($data);
        }

        return Inertia::render('import/Run', $data);
    }

    public function updateMapping(UpdateImportMappingRequest $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $target = $this->authorizeManage($request, $run);

        $delimiter = self::DELIMITERS[(string) $request->input('delimiter', 'semicolon')] ?? ';';
        $headerRow = (int) $request->input('header_row', $run->header_row);
        $encoding = $run->format === 'csv' ? (string) ($request->input('encoding') ?: ($run->encoding ?? 'UTF-8')) : null;
        $sheet = is_string($request->input('sheet')) && $request->input('sheet') !== '' ? (string) $request->input('sheet') : null;
        $preview = $this->previews->read($run, $encoding, $delimiter, $headerRow, $sheet);

        try {
            if ($preview['error'] !== null) {
                throw new ImportRunException($preview['error']);
            }

            /** @var array<string, mixed> $mapping */
            $mapping = (array) $request->input('mapping', []);
            /** @var array<string, mixed> $options */
            $options = (array) $request->input('options', []);

            $this->workflow->saveMapping($run, $target, $mapping, $options, $encoding, $delimiter, $headerRow, $preview['columns'], $preview['sheet'], $request->input('profile') === null ? null : (string) $request->input('profile'), $preview['headers']);
        } catch (ImportRunException $exception) {
            throw $this->invalid($exception, 'mapping');
        }

        return $this->done($request, $run);
    }

    public function validateRun(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $this->authorizeManage($request, $run);

        return $this->perform($request, $run, fn () => $this->workflow->queueValidation($run));
    }

    public function dryRun(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $this->authorizeManage($request, $run);

        return $this->perform($request, $run, fn () => $this->workflow->queueDryRun($run));
    }

    public function start(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $this->authorizeManage($request, $run);

        return $this->perform($request, $run, fn () => $this->workflow->start($run, $this->user($request)));
    }

    public function cancel(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $this->authorizeManage($request, $run);

        return $this->perform($request, $run, fn () => $this->workflow->cancel($run));
    }

    public function resume(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        if ($run->status === ImportStatus::Reverting) {
            $this->authorizeRevert($request, $run);
        } else {
            $this->authorizeManage($request, $run);
        }

        return $this->perform($request, $run, fn () => $this->workflow->resume($run));
    }

    public function revert(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $this->authorizeRevert($request, $run);

        return $this->perform($request, $run, fn () => $this->workflow->revert($run, $this->user($request)));
    }

    public function revertReport(Request $request, ImportRun $run): StreamedResponse
    {
        $this->authorizeRevert($request, $run);

        return $this->report->streamRevert($run);
    }

    public function destroyFile(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $this->authorizeManage($request, $run);

        return $this->perform($request, $run, fn () => $this->workflow->deleteFile($run, $this->user($request)));
    }

    public function errors(Request $request, ImportRun $run): StreamedResponse
    {
        $target = $this->authorizeManage($request, $run);

        return $this->report->stream($run, $target);
    }

    public function sample(Request $request, string $target): StreamedResponse
    {
        Gate::authorize('import.run');

        $resolved = $this->access->authorize($target, $this->user($request));
        $header = array_map(static fn (ImportField $field): string => (string) __($field->labelKey), $resolved->fields());

        return response()->streamDownload(static function () use ($header): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, ';', '"', '');
            fclose($out);
        }, 'import-'.$resolved->key().'-sample.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeManage(Request $request, ImportRun $run): ImportTarget
    {
        Gate::authorize('import.run');

        return $this->access->authorize($run->target, $this->user($request));
    }

    private function chosenTemplate(Request $request, ImportTarget $target): ?ImportTemplate
    {
        $id = $request->query('template');

        if (! is_string($id) || ! ctype_digit($id)) {
            return null;
        }

        return ImportTemplate::query()->where('target', $target->key())->whereKey((int) $id)->first();
    }

    private function authorizeRevert(Request $request, ImportRun $run): ImportTarget
    {
        if (! $this->features->active('import.undo')) {
            throw new HttpException(404);
        }

        Gate::authorize('import.undo');

        return $this->access->authorize($run->target, $this->user($request));
    }

    /**
     * @return array{enabled: bool, available: bool, pending: int, until: string|null, reverted: int, skipped: int, reasons: list<array{code: string, count: int, message: string}>, skipped_rows: list<array{row_number: int, reason: string, message: string}>}
     */
    private function revertPayload(ImportRun $run, ImportTarget $target, bool $manage): array
    {
        $enabled = $this->features->active('import.undo');
        $pending = $enabled ? $this->workflow->pendingReverts($run) : 0;
        $until = $pending === 0 ? null : ImportRunChange::query()->where('run_id', $run->id)->whereNull('revert_outcome')->max('expires_at');
        $attempted = in_array($run->status, [ImportStatus::Reverting, ImportStatus::Reverted, ImportStatus::PartiallyReverted], true) || $run->rows_reverted + $run->rows_revert_skipped > 0;
        $skipped = $attempted ? ImportRunChange::query()->where('run_id', $run->id)->where('revert_outcome', 'skipped')->orderBy('row_number')->get(['row_number', 'revert_reason']) : collect();

        return [
            'enabled' => $enabled,
            'available' => $enabled && $manage && $pending > 0 && Gate::allows('import.undo'),
            'pending' => $pending,
            'until' => is_string($until) ? Carbon::parse($until)->toIso8601String() : null,
            'reverted' => $run->rows_reverted,
            'skipped' => $run->rows_revert_skipped,
            'reasons' => array_values($skipped->groupBy('revert_reason')->map(fn ($rows, $code): array => ['code' => (string) $code, 'count' => $rows->count(), 'message' => $this->revertMessage((string) $code)])->all()),
            'skipped_rows' => array_values($skipped->take(50)->map(fn (ImportRunChange $change): array => ['row_number' => $change->row_number, 'reason' => (string) $change->revert_reason, 'message' => $this->revertMessage((string) $change->revert_reason)])->all()),
        ];
    }

    private function revertMessage(string $code): string
    {
        $keys = [
            'record_missing' => 'import::import.revert.reasons.record_missing',
            'modified_since_import' => 'import::import.revert.reasons.modified_since_import',
            'record_in_use' => 'import::import.revert.reasons.record_in_use',
            'key_conflict' => 'import::import.revert.reasons.key_conflict',
            'previous_value_invalid' => 'import::import.revert.reasons.previous_value_invalid',
            'insufficient_stock' => 'import::import.revert.reasons.insufficient_stock',
            'location_inactive' => 'import::import.revert.reasons.location_inactive',
            'invalid_movement' => 'import::import.revert.reasons.invalid_movement',
            'internal_error' => 'import::import.revert.reasons.internal_error',
        ];

        return (string) __($keys[$code] ?? $keys['internal_error']);
    }

    private function canManage(ImportTarget $target, User $user): bool
    {
        try {
            $this->access->authorize($target->key(), $user);

            return true;
        } catch (HttpException) {
            return false;
        }
    }

    private function perform(Request $request, ImportRun $run, callable $action): RedirectResponse|JsonResponse
    {
        try {
            $action();
        } catch (ImportRunException $exception) {
            throw $this->invalid($exception, 'import');
        }

        return $this->done($request, $run);
    }

    private function done(Request $request, ImportRun $run): RedirectResponse|JsonResponse
    {
        $run->refresh();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['run' => $this->summary($run)]);
        }

        return redirect()->route('import.runs.show', ['run' => $run->id]);
    }

    private function invalid(ImportRunException $exception, string $field): ValidationException
    {
        if ($exception->codeName === 'storage_unavailable') {
            throw new HttpException(503);
        }

        $field = str_starts_with($exception->codeName, 'profile_') ? 'profile' : $field;

        return ValidationException::withMessages([$field => [$this->message($exception->codeName)]])->status(422);
    }

    /**
     * @param  list<ImportOption>  $options
     * @return list<array<string, mixed>>
     */
    private function optionPayload(array $options): array
    {
        return array_map(fn (ImportOption $option): array => [
            'key' => $option->key,
            'label' => __($option->labelKey),
            'help' => $option->helpKey === null ? null : __($option->helpKey),
            'values' => array_map(static fn (string $value): array => ['value' => $value, 'label' => __($option->valueLabelKeys[$value] ?? $value)], $option->values),
            'default' => $option->default,
        ], $options);
    }

    /**
     * @return array{key: string, name: string, description: string, formats: list<string>}
     */
    private function profileSummary(ImportProfile $profile): array
    {
        return [
            'key' => $profile->key,
            'name' => (string) __($profile->nameKey()),
            'description' => (string) __($profile->descriptionKey()),
            'formats' => $profile->formats,
        ];
    }

    private function profileName(?string $key): ?string
    {
        $profile = $key === null ? null : $this->profiles->find($key);

        return $profile === null ? null : (string) __($profile->nameKey());
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, mixed>
     */
    private function profilePayload(ProfileAdvice $advice, array $headers): array
    {
        $selected = $advice->selected;

        return [
            'available' => array_map($this->profileSummary(...), $advice->available),
            'selected' => $selected?->key,
            'mismatch' => $selected !== null && $selected->missingRequired($selected->resolveColumns($headers)) !== [],
            'detected' => $advice->detected === null ? null : [
                ...$this->profileSummary($advice->detected->profile),
                'header_row' => $advice->detected->headerRow,
            ],
        ];
    }

    private function targetLabel(ImportTarget $target): string
    {
        return TargetLabel::of($target);
    }

    private function targetLabelFor(string $key): string
    {
        $target = $this->registry->find($key);

        return $target === null ? $key : $this->targetLabel($target);
    }

    private function message(string $code): string
    {
        return (string) __('import::issues.'.$code);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ImportRun $run): array
    {
        return [
            'id' => $run->id,
            'target' => $run->target,
            'target_label' => $this->targetLabelFor($run->target),
            'status' => $run->status->value,
            'phase' => $run->phase?->value,
            'original_name' => $run->original_name,
            'source_size' => $run->source_size,
            'rows' => [
                'total' => $run->rows_total,
                'current' => $run->current_row,
                'created' => $run->rows_created,
                'updated' => $run->rows_updated,
                'unchanged' => $run->rows_unchanged,
                'skipped' => $run->rows_skipped,
                'profile_skipped' => $run->rows_profile_skipped,
                'failed' => $run->rows_failed,
                'warning' => $run->rows_warning,
                'reverted' => $run->rows_reverted,
                'revert_skipped' => $run->rows_revert_skipped,
            ],
            'failure_code' => $run->failure_code,
            'failure_message' => $run->failure_code === null ? null : $this->message($run->failure_code),
            'file_available' => $run->hasFile(),
            'stalled' => $run->isStalled(),
            'created_at' => $run->created_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: int, finished_at: string|null}|null
     */
    private function previousRun(ImportRun $run): ?array
    {
        $previous = ImportRun::query()
            ->where('target', $run->target)
            ->where('source_sha256', $run->source_sha256)
            ->whereKeyNot($run->id)
            ->whereIn('status', [ImportStatus::Completed->value, ImportStatus::CompletedWithErrors->value])
            ->orderByDesc('id')
            ->first();

        return $previous === null ? null : ['id' => $previous->id, 'finished_at' => $previous->finished_at?->toIso8601String()];
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, page: int, has_more: bool, filter: string}
     */
    private function problems(Request $request, ImportRun $run, ImportTarget $target): array
    {
        $filter = in_array($request->query('filter'), ['errors', 'warnings'], true) ? (string) $request->query('filter') : 'all';
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) config('import.problems_per_page', 50);

        $query = ImportRunRow::query()
            ->where('run_id', $run->id)
            ->where('phase', $run->ledgerPhase()->value)
            ->orderBy('row_number');

        match ($filter) {
            'errors' => $query->where('outcome', 'failed'),
            'warnings' => $query->where('has_warning', true),
            default => $query->where(static function ($builder): void {
                $builder->where('outcome', 'failed')->orWhere('has_warning', true);
            }),
        };

        $rows = $query->offset(($page - 1) * $perPage)->limit($perPage + 1)->get();
        $locale = $run->locale;
        $labels = IssueSentences::fieldLabels($target->fields(), $locale);

        return [
            'data' => $rows->take($perPage)->map(fn (ImportRunRow $row): array => [
                'row_number' => $row->row_number,
                'outcome' => $row->outcome,
                'issues' => array_map(fn (array $issue): array => [
                    ...$issue,
                    'message' => IssueMessages::message($issue['code'], $target->module(), $locale),
                    'sentence' => IssueSentences::sentence($issue['code'], $target->module(), $row->row_number, $issue['field'] ?? null, $labels, $locale),
                ], $row->issues ?? []),
            ])->values()->all(),
            'page' => $page,
            'has_more' => $rows->count() > $perPage,
            'filter' => $filter,
        ];
    }

    /**
     * @return array{max_file_mb: int, max_rows: int}
     */
    private function limits(): array
    {
        return [
            'max_file_mb' => (int) floor((int) config('import.max_file_bytes') / 1048576),
            'max_rows' => (int) config('import.max_rows'),
        ];
    }

    private function tenantId(): int
    {
        return (int) ($this->tenants->currentTenantId() ?? 0);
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
