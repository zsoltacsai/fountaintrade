<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ConfirmUpdateActionRequest;
use App\Http\Requests\Admin\InstallUpdateRequest;
use App\Http\Requests\Admin\SyncHostFilesRequest;
use App\Updates\UpdateManager;
use App\Updates\UpdateRequestRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final readonly class UpdateController
{
    private const array ERRORS = [
        'not_configured' => 'admin.updates.error.not_configured',
        'agent_offline' => 'admin.updates.error.agent_offline',
        'not_installed' => 'admin.updates.error.not_installed',
        'busy' => 'admin.updates.error.busy',
        'unknown_version' => 'admin.updates.error.unknown_version',
        'not_installable' => 'admin.updates.error.not_installable',
        'nothing_to_roll_back_to' => 'admin.updates.error.nothing_to_roll_back_to',
        'nothing_to_sync' => 'admin.updates.error.nothing_to_sync',
        'inbox_unavailable' => 'admin.updates.error.inbox_unavailable',
    ];

    public function __construct(private UpdateManager $updates) {}

    public function index(): Response
    {
        return Inertia::render('admin/Updates', $this->updates->overview());
    }

    public function check(Request $request): RedirectResponse
    {
        return $this->dispatch($request, fn (): string => $this->updates->check(
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->email,
            $request->ip(),
        ));
    }

    public function install(InstallUpdateRequest $request): RedirectResponse
    {
        return $this->dispatch($request, fn (): string => $this->updates->install(
            (string) $request->validated('version'),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->email,
            $request->ip(),
        ));
    }

    public function syncHost(SyncHostFilesRequest $request): RedirectResponse
    {
        return $this->dispatch($request, fn (): string => $this->updates->syncHostFiles(
            (string) $request->validated('version'),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->email,
            $request->ip(),
        ));
    }

    public function rollback(ConfirmUpdateActionRequest $request): RedirectResponse
    {
        return $this->dispatch($request, fn (): string => $this->updates->rollback(
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->email,
            $request->ip(),
        ));
    }

    /**
     * @param  callable(): string  $action
     */
    private function dispatch(Request $request, callable $action): RedirectResponse
    {
        try {
            $action();
        } catch (UpdateRequestRefused $refusal) {
            throw ValidationException::withMessages([
                'update' => __(self::ERRORS[$refusal->reason] ?? 'admin.updates.error.inbox_unavailable'),
            ]);
        }

        return to_route('admin.updates.index');
    }
}
