<?php

declare(strict_types=1);

namespace FountainTrade\Import\Http\Controllers;

use App\Models\User;
use FountainTrade\Import\Http\Requests\SaveImportTemplateRequest;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportTemplate;
use FountainTrade\Import\Services\ImportAudit;
use FountainTrade\Import\Services\PreviewReader;
use FountainTrade\Import\Services\TargetAccess;
use FountainTrade\Import\Services\TemplateStore;
use FountainTrade\Import\Support\ImportRunException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class ImportTemplateController
{
    public function __construct(
        private TargetAccess $access,
        private TemplateStore $templates,
        private PreviewReader $previews,
        private ImportAudit $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('import.view');

        $target = $this->access->authorize((string) $request->query('target'), $this->user($request));

        return response()->json(['templates' => array_map(self::payload(...), $this->templates->forTarget($target->key()))]);
    }

    public function store(SaveImportTemplateRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('import.run');

        $user = $this->user($request);
        $run = ImportRun::query()->findOrFail((int) $request->input('run_id'));
        $this->access->authorize($run->target, $user);

        $preview = $this->previews->read($run, $run->encoding, $run->delimiter, $run->header_row, $run->sheet);

        try {
            if ($preview['error'] !== null) {
                throw new ImportRunException($preview['error']);
            }

            $template = $this->templates->save($run, (string) $request->input('name'), $preview['headers'], $user);
        } catch (ImportRunException $exception) {
            throw ValidationException::withMessages(['template' => [(string) __('import::issues.'.$exception->codeName)]])->status(422);
        }

        $this->audit->recordTemplate('import.template.saved', $template, $user->id);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['template' => self::payload($template)], 201);
        }

        return redirect()->route('import.runs.show', ['run' => $run->id]);
    }

    public function destroy(Request $request, ImportTemplate $template): RedirectResponse|JsonResponse
    {
        Gate::authorize('import.run');

        $user = $this->user($request);
        $this->access->authorize($template->target, $user);

        $this->audit->recordTemplate('import.template.deleted', $template, $user->id);
        $template->delete();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        return back();
    }

    /**
     * @return array{id: int, name: string, target: string, format: string, format_options: array<string, mixed>}
     */
    public static function payload(ImportTemplate $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'target' => $template->target,
            'format' => $template->format,
            'format_options' => $template->format_options,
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
