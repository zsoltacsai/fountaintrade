<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Trial;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class TrialClaims
{
    public function __construct(
        private ConfigRepository $config,
        private DatabaseManager $database,
    ) {}

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    /**
     * @return list<array{kind: string, hash: string}>
     */
    public function identities(?string $taxNumber, string ...$emails): array
    {
        $identities = [];

        $tax = $taxNumber === null ? '' : strtolower((string) preg_replace('/[^0-9a-z]/i', '', $taxNumber));

        if ($tax !== '') {
            $identities[] = ['kind' => 'tax', 'hash' => $this->hash('tax', $tax)];
        }

        foreach ($emails as $email) {
            $normalized = strtolower(trim($email));

            if ($normalized !== '') {
                $identities[] = ['kind' => 'email', 'hash' => $this->hash('email', $normalized)];
            }
        }

        return array_values(array_unique($identities, SORT_REGULAR));
    }

    /**
     * @param  list<array{kind: string, hash: string}>  $identities
     */
    public function claim(int $tenantId, array $identities, CarbonImmutable $now): bool
    {
        $retainUntil = $now->addMonths($this->retentionMonths());

        try {
            $this->database->transaction(function () use ($tenantId, $identities, $now, $retainUntil): void {
                foreach ($identities as $identity) {
                    $this->database->table('billing_trial_claims')->insert([
                        'tenant_id' => $tenantId,
                        'kind' => $identity['kind'],
                        'identity_hash' => $identity['hash'],
                        'claimed_at' => $now,
                        'retain_until' => $retainUntil,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * @param  list<array{kind: string, hash: string}>  $identities
     */
    public function heldBy(int $tenantId, array $identities): bool
    {
        foreach ($identities as $identity) {
            $owner = $this->database->table('billing_trial_claims')
                ->where('kind', $identity['kind'])
                ->where('identity_hash', $identity['hash'])
                ->value('tenant_id');

            if ($owner !== null && (int) $owner === $tenantId) {
                return true;
            }
        }

        return false;
    }

    public function release(int $tenantId): void
    {
        $this->database->table('billing_trial_claims')->where('tenant_id', $tenantId)->delete();
    }

    public function prune(CarbonImmutable $now): int
    {
        return $this->database->table('billing_trial_claims')->where('retain_until', '<', $now)->delete();
    }

    private function hash(string $kind, string $value): string
    {
        return hash_hmac('sha256', $kind.'|'.$value, $this->key());
    }

    private function key(): string
    {
        $key = $this->config->get('billing.identity_key');

        return is_string($key) ? $key : '';
    }

    private function retentionMonths(): int
    {
        $months = $this->config->get('billing.claim_retention_months', 24);

        return is_int($months) && $months > 0 ? $months : 24;
    }
}
