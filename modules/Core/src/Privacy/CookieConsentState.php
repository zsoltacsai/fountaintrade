<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\ConsentChoice;
use FountainTrade\Core\Contracts\Privacy\ConsentDecision;
use FountainTrade\Core\Contracts\Privacy\ConsentModel;
use FountainTrade\Core\Contracts\Privacy\ConsentState;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Request;
use JsonException;
use Throwable;

final readonly class CookieConsentState implements ConsentState
{
    public function __construct(
        private ConfigRepository $config,
        private PrivacyRegimes $regimes,
        private TenantContext $tenants,
    ) {}

    /**
     * @return non-empty-string
     */
    public function cookieName(): string
    {
        $name = $this->config->get('core_privacy.consent_cookie');

        return is_string($name) && $name !== '' ? $name : 'vendolum_consent';
    }

    public function decision(Request $request): ConsentDecision
    {
        $gpc = $this->globalPrivacyControl($request);
        $stored = $this->stored($request);

        if ($stored === null) {
            return new ConsentDecision(
                categories: $this->undecidedCategories($gpc),
                policyVersion: null,
                decidedAt: null,
                globalPrivacyControl: $gpc,
            );
        }

        $categories = $this->defaults();

        foreach (ConsentCategory::optional() as $category) {
            $categories[$category->value] = $stored['categories'][$category->value] ?? false;
        }

        if ($gpc) {
            foreach (ConsentCategory::optional() as $category) {
                $categories[$category->value] = false;
            }
        }

        return new ConsentDecision($categories, $stored['version'], $stored['decided_at'], $gpc);
    }

    public function allows(Request $request, ConsentCategory $category): bool
    {
        return $this->decision($request)->allows($category);
    }

    public function globalPrivacyControl(Request $request): bool
    {
        return $request->header('Sec-GPC') === '1';
    }

    /**
     * @throws JsonException
     */
    public function encode(ConsentChoice $choice): string
    {
        $categories = [];

        foreach (ConsentCategory::optional() as $category) {
            $categories[$category->value] = $choice->allows($category);
        }

        return json_encode([
            'version' => $choice->policyVersion,
            'categories' => $categories,
            'decided_at' => CarbonImmutable::now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, bool>
     */
    private function undecidedCategories(bool $globalPrivacyControl): array
    {
        $categories = $this->defaults();

        if ($globalPrivacyControl || ! $this->tenantDefaultsToOptOut()) {
            return $categories;
        }

        foreach (ConsentCategory::optional() as $category) {
            $categories[$category->value] = true;
        }

        return $categories;
    }

    private function tenantDefaultsToOptOut(): bool
    {
        if ($this->tenants->currentTenantId() === null) {
            return false;
        }

        try {
            return $this->regimes->forCurrentTenant()->consentModel === ConsentModel::OptOut;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, bool>
     */
    private function defaults(): array
    {
        return [
            ConsentCategory::Necessary->value => true,
            ConsentCategory::Analytics->value => false,
            ConsentCategory::Marketing->value => false,
        ];
    }

    /**
     * @return array{version: string, categories: array<string, bool>, decided_at: CarbonImmutable}|null
     */
    private function stored(Request $request): ?array
    {
        $raw = $request->cookie($this->cookieName());

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            $data = json_decode($raw, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data) || ! is_string($data['version'] ?? null) || ! is_array($data['categories'] ?? null) || ! is_string($data['decided_at'] ?? null)) {
            return null;
        }

        if ($data['version'] !== (string) $this->config->get('core_privacy.policy_version')) {
            return null;
        }

        try {
            $decidedAt = CarbonImmutable::parse($data['decided_at']);
        } catch (Throwable) {
            return null;
        }

        $categories = [];

        foreach (ConsentCategory::optional() as $category) {
            $categories[$category->value] = ($data['categories'][$category->value] ?? false) === true;
        }

        return ['version' => $data['version'], 'categories' => $categories, 'decided_at' => $decidedAt];
    }
}
