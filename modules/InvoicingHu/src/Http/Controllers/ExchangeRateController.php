<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateBasis;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateRefused;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateSettings;
use FountainTrade\InvoicingHu\ExchangeRates\HungarianExchangeRateResolver;
use FountainTrade\InvoicingHu\Http\Requests\DeclareExchangeRateRequest;
use FountainTrade\InvoicingHu\Models\ExchangeRateSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ExchangeRateController
{
    public function __construct(private ExchangeRateSettings $settings) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $payload = $this->payload($this->settings->current($actor));
        } catch (ExchangeRateRefused $refused) {
            $this->fail($refused);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('invoicing/hu/ExchangeRate', $payload);
    }

    public function declare(DeclareExchangeRateRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);
        $notifiedOn = $request->validated('notified_on');

        try {
            $setting = $this->settings->declare(
                $actor,
                ExchangeRateBasis::from((string) $request->validated('basis')),
                is_string($notifiedOn) ? CarbonImmutable::parse($notifiedOn) : null,
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ExchangeRateRefused $refused) {
            $this->fail($refused);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($this->payload($setting));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __('invoicing-hu::exchange-rate.declared')]);

        return back();
    }

    public function revoke(Request $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->settings->revoke($actor, $request->ip(), $request->userAgent());
        } catch (ExchangeRateRefused $refused) {
            $this->fail($refused);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($this->payload(null));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __('invoicing-hu::exchange-rate.revoked')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?ExchangeRateSetting $setting): array
    {
        return [
            'basis' => $setting?->basis->value,
            'notified_on' => $setting?->notified_on?->toDateString(),
            'declared_at' => $setting?->declared_at->toIso8601String(),
            'locked_until' => $setting === null ? null : ExchangeRateSettings::lockedUntil($setting)?->toDateString(),
            'currencies' => HungarianExchangeRateResolver::currencies(),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function fail(ExchangeRateRefused $refused): never
    {
        abort_if($refused->reason === ExchangeRateRefused::UNAVAILABLE, 403);

        $field = match ($refused->reason) {
            ExchangeRateRefused::NOTIFICATION_REQUIRED => 'notified_on',
            default => 'basis',
        };

        throw ValidationException::withMessages([
            $field => match ($refused->reason) {
                ExchangeRateRefused::NOTIFICATION_REQUIRED => __('invoicing-hu::exchange-rate.errors.notification_required'),
                ExchangeRateRefused::NOT_DECLARED => __('invoicing-hu::exchange-rate.errors.not_declared'),
                default => __('invoicing-hu::exchange-rate.errors.basis_locked'),
            },
        ]);
    }
}
