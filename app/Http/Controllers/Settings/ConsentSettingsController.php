<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use FountainTrade\Core\Contracts\Privacy\ConsentRecord;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final readonly class ConsentSettingsController
{
    private const int HISTORY_LIMIT = 20;

    public function __construct(
        private ConsentLog $consentLog,
        private PrivacyRegimes $regimes,
        private TenantContext $tenants,
    ) {}

    public function edit(Request $request): Response
    {
        $configured = config('core_privacy.visitor_cookie');
        $cookie = $request->cookie(is_string($configured) && $configured !== '' ? $configured : 'vendolum_visitor');
        $visitorId = is_string($cookie) && $cookie !== '' ? $cookie : null;
        $user = $request->user();

        $history = $this->consentLog->history($visitorId, $user?->getAuthIdentifier() === null ? null : (int) $user->getAuthIdentifier(), self::HISTORY_LIMIT);

        return Inertia::render('settings/Privacy', [
            'history' => array_map(static fn (ConsentRecord $record): array => [
                'id' => $record->id,
                'categories' => $record->categories,
                'policyVersion' => $record->policyVersion,
                'source' => $record->source,
                'globalPrivacyControl' => $record->globalPrivacyControl,
                'recordedAt' => $record->recordedAt->toIso8601String(),
            ], $history),
            'defaultModel' => $this->defaultModel(),
        ]);
    }

    private function defaultModel(): ?string
    {
        if ($this->tenants->currentTenantId() === null) {
            return null;
        }

        try {
            return $this->regimes->forCurrentTenant()->consentModel->value;
        } catch (Throwable) {
            return null;
        }
    }
}
