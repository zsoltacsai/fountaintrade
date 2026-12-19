<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use SensitiveParameter;

final readonly class ReceiptProductionCredentialManager
{
    public function __construct(
        private ReceiptProductionGate $gate,
        private ReceiptProductionApprovalLookup $approvals,
        private ReceiptDataCredentials $credentials,
        private NavReceiptAuthToken $authToken,
        private AuditLog $audit,
    ) {}

    /**
     * @param  array<string, string>  $values
     *
     * @throws ReceiptProductionRefused
     */
    public function submit(User $actor, #[SensitiveParameter] array $values, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        [$tenantId, $profile] = $this->gate->assertMayChange($actor, $password);

        if (! $this->gate->platformEnabled()) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::UNAVAILABLE);
        }

        if (! $this->approvals->isApproved($tenantId)) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::NOT_APPROVED);
        }

        $complete = $this->completeValues($values);
        $taxpayerId = NavTaxpayerId::fromTaxNumber($complete['tax_number']);
        $seller = NavTaxpayerId::fromTaxNumber((string) $profile->taxNumber);

        if ($taxpayerId === null || $seller === null || $taxpayerId !== $seller) {
            throw ReceiptProductionRefused::because(ReceiptProductionRefused::TAX_NUMBER_MISMATCH);
        }

        $token = $this->authToken->authenticate(new NavTechnicalUserCredentials($complete), NavEnvironment::Production, verification: true);

        if ($token === null) {
            $this->record('receipt_data.production_credentials.verification_failed', $tenantId, $actor, $ip, $userAgent);

            throw ReceiptProductionRefused::because(ReceiptProductionRefused::VERIFICATION_FAILED);
        }

        $this->credentials->saveProduction($complete, $actor->id, $ip, $userAgent, verified: true);
    }

    /**
     * @throws ReceiptProductionRefused
     */
    public function revoke(User $actor, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        $this->gate->assertMayChange($actor, $password);
        $this->credentials->revokeProduction($actor->id, $ip, $userAgent);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     *
     * @throws ReceiptProductionRefused
     */
    private function completeValues(#[SensitiveParameter] array $values): array
    {
        $complete = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $value = trim((string) ($values[$field] ?? ''));

            if ($value === '') {
                throw ReceiptProductionRefused::because(ReceiptProductionRefused::CREDENTIALS_INCOMPLETE);
            }

            $complete[$field] = $value;
        }

        return $complete;
    }

    private function record(string $action, int $tenantId, User $actor, ?string $ip, ?string $userAgent): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'receipt_data_production_credentials',
            subjectId: 'production',
            context: ['environment' => 'production'],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));
    }
}
