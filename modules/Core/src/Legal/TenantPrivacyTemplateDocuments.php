<?php

declare(strict_types=1);

namespace FountainTrade\Core\Legal;

use FountainTrade\Core\Contracts\Legal\LegalDocument;
use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use FountainTrade\Core\Contracts\Legal\TenantPrivacyTemplates;
use FountainTrade\Core\Contracts\Privacy\ConsentModel;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegime;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimeKey;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestData;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use FountainTrade\Core\Contracts\Privacy\TransferMechanism;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Translation\Translator;

final readonly class TenantPrivacyTemplateDocuments implements TenantPrivacyTemplates
{
    public function __construct(
        private LegalDocuments $documents,
        private PrivacyRegimes $regimes,
        private ConfigRepository $config,
        private TenantLegalDetails $details,
        private Translator $translator,
    ) {}

    public function keys(): array
    {
        return self::KEYS;
    }

    public function forTenant(int $tenantId, string $key, string $locale, ?PrivacyRequestData $request = null): ?LegalDocument
    {
        if (! in_array($key, $this->keys(), true)) {
            return null;
        }

        return $this->documents->find($key, $locale, [
            ...$this->controller($tenantId),
            ...$this->regimeVariables($this->regimes->forTenant($tenantId), $locale),
            ...$this->requestVariables($request, $locale),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function controller(int $tenantId): array
    {
        $variables = [];

        foreach ($this->details->forTenant($tenantId) as $name => $value) {
            $variables['controller.'.$name] = $value;
        }

        return $variables;
    }

    /**
     * @return array<string, string>
     */
    private function regimeVariables(PrivacyRegime $regime, string $locale): array
    {
        $laws = $regime->laws;

        if ($regime->stateLaw !== null) {
            $laws[] = $regime->stateLaw;
        }

        return [
            'regime.name' => $this->text($this->nameKey($regime->key), $locale),
            'regime.laws' => implode(', ', $laws),
            'regime.authority' => $regime->authorityName.' ('.$regime->authorityUrl.')',
            'regime.request_deadline' => $this->text('core::templates.deadline.within', $locale, ['days' => $regime->requestDeadlineDays]),
            'regime.request_extension' => $this->text('core::templates.deadline.extension', $locale, ['days' => $regime->requestExtensionDays]),
            'regime.rights' => $this->text($this->rightsKey($regime->key), $locale),
            'regime.legal_bases' => $this->text($this->basesKey($regime->key), $locale),
            'regime.consent' => $this->text($regime->consentModel === ConsentModel::OptIn ? 'core::templates.consent.opt_in' : 'core::templates.consent.opt_out', $locale),
            'regime.transfers' => $this->text($this->transferKey($regime->transferMechanism), $locale),
            'regime.breach' => $regime->breachNoticeHours === null
                ? $this->text('core::templates.breach.none', $locale)
                : $this->text('core::templates.breach.hours', $locale, ['hours' => $regime->breachNoticeHours]),
            'retention.years' => (string) $regime->accountingRetentionYears,
            'retention.verification' => $regime->accountingRetentionVerified ? '' : $this->text('core::templates.retention.unverified', $locale),
            'retention.audit_days' => $this->number('core_audit.retention_days', 365),
            'retention.export_days' => $this->number('core_retention.tenant_export_days', 7),
            'retention.receipt_email_days' => $this->number('pos.offline.conflict_email_days', 14),
            'retention.deletion_grace_days' => $this->number('core_retention.tenant_delete_grace_days', 30),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function requestVariables(?PrivacyRequestData $request, string $locale): array
    {
        if ($request === null) {
            return [];
        }

        return array_filter([
            'request.reference' => '#'.$request->id,
            'request.type' => $this->text($this->requestTypeKey($request->type), $locale),
            'request.received_at' => $request->receivedAt->toDateString(),
            'request.due_at' => $request->effectiveDueAt()->toDateString(),
            'request.extended_until' => $request->extendedUntil?->toDateString() ?? '',
        ], static fn (string $value): bool => $value !== '');
    }

    private function nameKey(PrivacyRegimeKey $key): string
    {
        return match ($key) {
            PrivacyRegimeKey::Eu => 'core::privacy.regimes.eu.name',
            PrivacyRegimeKey::Uk => 'core::privacy.regimes.uk.name',
            PrivacyRegimeKey::Us => 'core::privacy.regimes.us.name',
            PrivacyRegimeKey::Other => 'core::privacy.regimes.other.name',
        };
    }

    private function rightsKey(PrivacyRegimeKey $key): string
    {
        return match ($key) {
            PrivacyRegimeKey::Eu => 'core::templates.rights.eu',
            PrivacyRegimeKey::Uk => 'core::templates.rights.uk',
            PrivacyRegimeKey::Us => 'core::templates.rights.us',
            PrivacyRegimeKey::Other => 'core::templates.rights.other',
        };
    }

    private function basesKey(PrivacyRegimeKey $key): string
    {
        return match ($key) {
            PrivacyRegimeKey::Eu, PrivacyRegimeKey::Uk => 'core::templates.bases.gdpr',
            PrivacyRegimeKey::Us => 'core::templates.bases.us',
            PrivacyRegimeKey::Other => 'core::templates.bases.other',
        };
    }

    private function transferKey(TransferMechanism $mechanism): string
    {
        return match ($mechanism) {
            TransferMechanism::StandardContractualClauses => 'core::templates.transfers.scc',
            TransferMechanism::UkAddendum => 'core::templates.transfers.uk_addendum',
            TransferMechanism::ContractualTerms => 'core::templates.transfers.contractual_terms',
        };
    }

    private function requestTypeKey(PrivacyRequestType $type): string
    {
        return match ($type) {
            PrivacyRequestType::Access => 'core::privacy.requests.types.access',
            PrivacyRequestType::Rectification => 'core::privacy.requests.types.rectification',
            PrivacyRequestType::Erasure => 'core::privacy.requests.types.erasure',
            PrivacyRequestType::Portability => 'core::privacy.requests.types.portability',
            PrivacyRequestType::Objection => 'core::privacy.requests.types.objection',
        };
    }

    /**
     * @param  array<string, int|string>  $replace
     */
    private function text(string $key, string $locale, array $replace = []): string
    {
        $text = $this->translator->get($key, $replace, $locale);

        return is_string($text) ? $text : '';
    }

    private function number(string $key, int $default): string
    {
        $value = $this->config->get($key, $default);

        return (string) (is_numeric($value) ? (int) $value : $default);
    }
}
