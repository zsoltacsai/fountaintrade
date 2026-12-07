<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use FountainTrade\Core\Contracts\Privacy\PrivacyRegime;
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

        if ($this->wantsJson($request)) {
            return response()->json(['regime' => $payload]);
        }

        return Inertia::render('core/PrivacyRegime', [
            'regime' => $payload,
            'reviewed' => (bool) config('legal.reviewed', false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function serialize(PrivacyRegime $regime): array
    {
        $key = $regime->key->value;

        return [
            'key' => $key,
            'name' => __('core::privacy.regimes.'.$key.'.name'),
            'summary' => __('core::privacy.regimes.'.$key.'.summary'),
            'country_code' => $regime->countryCode,
            'us_state' => $regime->usState,
            'laws' => $regime->laws,
            'state_law' => $regime->stateLaw,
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
