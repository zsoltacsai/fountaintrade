<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use FountainTrade\Core\Contracts\Privacy\PrivacyRegime;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimeKey;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class PrivacyRegimeController
{
    use ChoosesResponseFormat;

    public function __construct(private PrivacyRegimes $regimes) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.settings.view');

        $regime = $this->regimes->forCurrentTenant();
        $payload = self::serialize($regime);
        $reviewed = (bool) config('legal.reviewed', false);

        if ($this->wantsJson($request)) {
            return response()->json(['regime' => $payload, 'reviewed' => $reviewed]);
        }

        return Inertia::render('core/PrivacyRegime', [
            'regime' => $payload,
            'reviewed' => $reviewed,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function serialize(PrivacyRegime $regime): array
    {
        $key = $regime->key->value;
        [$name, $summary] = match ($regime->key) {
            PrivacyRegimeKey::Eu => [__('core::privacy.regimes.eu.name'), __('core::privacy.regimes.eu.summary')],
            PrivacyRegimeKey::Uk => [__('core::privacy.regimes.uk.name'), __('core::privacy.regimes.uk.summary')],
            PrivacyRegimeKey::Us => [__('core::privacy.regimes.us.name'), __('core::privacy.regimes.us.summary')],
            PrivacyRegimeKey::Other => [__('core::privacy.regimes.other.name'), __('core::privacy.regimes.other.summary')],
        };

        return [
            'key' => $key,
            'name' => $name,
            'summary' => $summary,
            'country_code' => $regime->countryCode,
            'us_state' => $regime->usState,
            'laws' => $regime->laws,
            'state_law' => $regime->stateLaw,
            'state_law_verified' => $regime->stateLawVerified,
            'authority' => ['name' => $regime->authorityName, 'url' => $regime->authorityUrl],
            'request_deadline_days' => $regime->requestDeadlineDays,
            'request_extension_days' => $regime->requestExtensionDays,
            'breach_notice_hours' => $regime->breachNoticeHours,
            'consent_model' => $regime->consentModel->value,
            'honors_gpc' => $regime->honorsGlobalPrivacyControl,
            'requires_sale_opt_out' => $regime->requiresSaleOptOut,
            'transfer_mechanism' => $regime->transferMechanism->value,
            'accounting_retention_years' => $regime->accountingRetentionYears,
            'accounting_retention_verified' => $regime->accountingRetentionVerified,
            'dpa_annex' => $regime->dpaAnnex,
        ];
    }
}
