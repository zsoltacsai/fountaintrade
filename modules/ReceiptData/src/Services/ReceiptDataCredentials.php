<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Models\ReceiptProductionCredential;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class ReceiptDataCredentials
{
    public function __construct(
        private NavTechnicalUserSettingsDirectory $sandbox,
        private AuditLog $audit,
        private TenantContext $tenantContext,
    ) {}

    public function for(NavEnvironment $environment): ?NavTechnicalUserCredentials
    {
        if ($environment === NavEnvironment::Sandbox) {
            return $this->sandbox->credentials();
        }

        $values = ReceiptProductionCredential::query()->value('credentials');

        return is_array($values) ? new NavTechnicalUserCredentials($values) : null;
    }

    public function productionSavedOn(): ?CarbonImmutable
    {
        $createdAt = ReceiptProductionCredential::query()->value('created_at');

        return $createdAt === null ? null : CarbonImmutable::parse($createdAt)->setTimezone('Europe/Budapest')->startOfDay();
    }

    /**
     * @param  array<string, string>  $values
     */
    public function saveProduction(#[SensitiveParameter] array $values, ?int $actorId = null, ?string $ip = null, ?string $userAgent = null, bool $verified = false): NavTechnicalUserCredentials
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? throw MissingTenantContext::forModel(ReceiptProductionCredential::class));
        $filtered = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $value = trim((string) ($values[$field] ?? ''));

            if ($value === '') {
                throw new InvalidArgumentException(sprintf('The production credential field [%s] is required.', $field));
            }

            $filtered[$field] = $value;
        }

        $setting = ReceiptProductionCredential::query()->firstOrNew();
        $created = ! $setting->exists;
        $setting->forceFill(['credentials' => $filtered, 'verified_at' => $verified ? now() : null, 'saved_by' => $actorId])->save();

        $this->audit->record(new AuditEntry(
            action: 'receipt_data.production_credentials.saved',
            tenantId: $tenantId,
            subjectType: 'receipt_data_production_credentials',
            subjectId: $setting->id,
            context: ['created' => $created, 'fields' => NavTechnicalUserCredentials::FIELDS, 'verified' => $verified],
            actorId: $actorId,
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: CarbonImmutable::now(),
        ));

        return new NavTechnicalUserCredentials($filtered);
    }

    public function revokeProduction(?int $actorId = null, ?string $ip = null, ?string $userAgent = null): bool
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? throw MissingTenantContext::forModel(ReceiptProductionCredential::class));
        $setting = ReceiptProductionCredential::query()->first();

        if ($setting === null) {
            return false;
        }

        $setting->delete();

        $this->audit->record(new AuditEntry(
            action: 'receipt_data.production_credentials.revoked',
            tenantId: $tenantId,
            subjectType: 'receipt_data_production_credentials',
            subjectId: $setting->id,
            context: ['fields' => NavTechnicalUserCredentials::FIELDS],
            actorId: $actorId,
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: CarbonImmutable::now(),
        ));

        return true;
    }
}
