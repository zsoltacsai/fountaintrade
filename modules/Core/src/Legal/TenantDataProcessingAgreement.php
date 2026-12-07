<?php

declare(strict_types=1);

namespace FountainTrade\Core\Legal;

use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Contracts\Legal\LegalDocument;
use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantProfile;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class TenantDataProcessingAgreement implements DataProcessingAgreement
{
    private const string KEY = 'dpa';

    public function __construct(
        private LegalDocuments $documents,
        private PrivacyRegimes $regimes,
        private ConfigRepository $config,
    ) {}

    public function forTenant(int $tenantId, string $locale): ?LegalDocument
    {
        $variables = $this->variables($tenantId);
        $main = $this->documents->find(self::KEY, $locale, $variables);
        $annex = $this->documents->findAnnex(self::KEY, $this->annexKeyForTenant($tenantId), $locale, $variables);

        return $main === null ? null : $this->combine($main, $annex === null ? [] : [$annex]);
    }

    public function forPublic(string $locale): ?LegalDocument
    {
        $main = $this->documents->find(self::KEY, $locale);

        if ($main === null) {
            return null;
        }

        $annexes = [];

        foreach (array_keys($this->annexDefinitions()) as $annex) {
            $document = $this->documents->findAnnex(self::KEY, (string) $annex, $locale);

            if ($document !== null) {
                $annexes[] = $document;
            }
        }

        return $this->combine($main, $annexes);
    }

    public function annexKeyForTenant(int $tenantId): string
    {
        return $this->regimes->forTenant($tenantId)->dpaAnnex;
    }

    /**
     * @param  list<LegalDocument>  $annexes
     */
    private function combine(LegalDocument $main, array $annexes): LegalDocument
    {
        $markdown = $main->markdown;
        $html = $main->html;
        $sections = $main->sections;

        foreach ($annexes as $annex) {
            $markdown .= "\n\n".$annex->markdown;
            $html .= "\n".$annex->html;
            $sections = [...$sections, ...$annex->sections];
        }

        return new LegalDocument(
            key: $main->key,
            title: $main->title,
            html: $html,
            version: $main->version,
            updatedAt: $main->updatedAt,
            reviewed: $main->reviewed,
            translated: $main->translated,
            sections: $sections,
            markdown: $markdown,
            hash: hash('sha256', $markdown),
        );
    }

    /**
     * @return array<string, string>
     */
    private function variables(int $tenantId): array
    {
        $tenant = Tenant::query()->withTrashed()->find($tenantId);
        $profile = TenantProfile::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->first();

        if ($tenant === null || $profile === null) {
            return [];
        }

        $street = trim(implode(' ', array_filter([
            $profile->headquarters_street_name,
            $profile->headquarters_street_type,
            $profile->headquarters_house_number,
        ], static fn (mixed $part): bool => is_string($part) && $part !== '')));

        $address = implode(', ', array_filter([
            $profile->headquarters_postal_code,
            $profile->headquarters_city,
            $street,
            $profile->headquarters_country,
        ], static fn (mixed $part): bool => is_string($part) && $part !== ''));

        return array_filter([
            'customer.legal_name' => (string) $profile->legal_name,
            'customer.address' => $address,
            'customer.tax_number' => (string) $profile->tax_number,
            'customer.contact_email' => (string) $profile->contact_email,
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function annexDefinitions(): array
    {
        $annexes = $this->config->get('legal.documents.'.self::KEY.'.annexes');

        return is_array($annexes) ? $annexes : [];
    }
}
