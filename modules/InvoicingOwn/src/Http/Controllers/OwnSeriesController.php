<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use App\Models\User;
use FountainTrade\InvoicingOwn\Http\Requests\OpenOwnSeriesRequest;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Numbering\NumberingRefused;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class OwnSeriesController
{
    public function __construct(private OwnSeriesManager $series) {}

    public function store(OpenOwnSeriesRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $series = $this->series->openSeries(
                $actor->id,
                (string) $request->validated('prefix'),
                $request->validated('pattern') === null ? null : (string) $request->validated('pattern'),
                $request->validated('year') === null ? null : (int) $request->validated('year'),
                $request->validated('sequence_width') === null ? null : (int) $request->validated('sequence_width'),
            );
        } catch (NumberingRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, (string) __('invoicing-own::own.series.opened'), $series, 201);
    }

    public function close(Request $request, int $series): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $closed = $this->series->close($actor->id, $series);
        } catch (NumberingRefused $refused) {
            abort_if($refused->reason === 'series_not_found', 404);
            $this->fail($refused);
        }

        return $this->respond($request, (string) __('invoicing-own::own.series.closed'), $closed, 200);
    }

    private function respond(Request $request, string $message, OwnSeries $series, int $status): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['series' => self::present($series)], $status);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function fail(NumberingRefused $refused): never
    {
        throw ValidationException::withMessages([
            'prefix' => match ($refused->reason) {
                'numbering_not_confirmed' => __('invoicing-own::own.series.errors.numbering_not_confirmed'),
                'not_activated' => __('invoicing-own::own.series.errors.not_activated'),
                'feature_disabled', 'package_not_entitled', 'not_authorized' => __('invoicing-own::own.series.errors.not_permitted'),
                'open_series_exists' => __('invoicing-own::own.series.errors.open_series_exists'),
                'prefix_taken' => __('invoicing-own::own.series.errors.prefix_taken'),
                'series_closed' => __('invoicing-own::own.series.errors.series_closed'),
                'profile_rejects_numbering' => __('invoicing-own::own.series.errors.profile_rejects_numbering'),
                default => __('invoicing-own::own.series.errors.invalid_numbering'),
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(OwnSeries $series): array
    {
        return [
            'id' => $series->id,
            'prefix' => $series->prefix,
            'pattern' => $series->pattern,
            'sequence_width' => $series->sequence_width,
            'year' => $series->year,
            'next_sequence' => $series->next_sequence,
            'last_issued_date' => $series->last_issued_date?->toDateString(),
            'open' => $series->isOpen(),
        ];
    }
}
