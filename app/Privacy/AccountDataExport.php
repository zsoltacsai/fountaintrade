<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Models\User;
use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use FountainTrade\Core\Contracts\Privacy\ConsentRecord;
use Illuminate\Database\DatabaseManager;
use stdClass;

final readonly class AccountDataExport
{
    public function __construct(
        private DatabaseManager $database,
        private ConsentLog $consentLog,
    ) {}

    /**
     * @return array<string, list<array<string, scalar|null>>>
     */
    public function for(User $user): array
    {
        return [
            'account' => [[
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'locale' => $user->locale,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
                'privacy_accepted_at' => $user->privacy_accepted_at?->toIso8601String(),
                'newsletter_consent_at' => $user->newsletter_consent_at?->toIso8601String(),
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'created_at' => $user->created_at?->toIso8601String(),
            ]],
            'memberships' => $this->memberships($user),
            'consents' => array_map(static fn (ConsentRecord $record): array => [
                'id' => $record->id,
                'analytics' => ($record->categories['analytics'] ?? false) === true,
                'marketing' => ($record->categories['marketing'] ?? false) === true,
                'source' => $record->source,
                'policy_version' => $record->policyVersion,
                'global_privacy_control' => $record->globalPrivacyControl,
                'recorded_at' => $record->recordedAt->toIso8601String(),
            ], $this->consentLog->history(null, (int) $user->getKey(), 200)),
        ];
    }

    /**
     * @return list<array<string, scalar|null>>
     */
    private function memberships(User $user): array
    {
        $rows = $this->database->table('core_tenant_user')
            ->join('tenants', 'tenants.id', '=', 'core_tenant_user.tenant_id')
            ->where('core_tenant_user.user_id', $user->getKey())
            ->orderBy('core_tenant_user.id')
            ->get(['tenants.id as tenant_id', 'tenants.name as tenant_name', 'core_tenant_user.status', 'core_tenant_user.joined_at'])
            ->map(static fn (stdClass $row): array => [
                'tenant_id' => (int) $row->tenant_id,
                'tenant_name' => (string) $row->tenant_name,
                'status' => (string) $row->status,
                'joined_at' => $row->joined_at === null ? null : (string) $row->joined_at,
            ])
            ->all();

        return array_values($rows);
    }
}
