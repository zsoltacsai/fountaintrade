<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use Illuminate\Database\DatabaseManager;
use stdClass;

final readonly class CoreTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public const int PRIORITY = 1000;

    public function __construct(private DatabaseManager $database) {}

    public function priority(): int
    {
        return self::PRIORITY;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $members = $this->database->table('core_tenant_user')
            ->join('users', 'users.id', '=', 'core_tenant_user.user_id')
            ->where('core_tenant_user.tenant_id', $tenantId)
            ->orderBy('core_tenant_user.id')
            ->get(['users.id', 'users.name', 'users.email', 'core_tenant_user.status', 'core_tenant_user.joined_at'])
            ->map(static fn (stdClass $row): array => [
                'record' => 'member',
                'user_id' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'status' => (string) $row->status,
                'joined_at' => $row->joined_at === null ? null : (string) $row->joined_at,
            ])
            ->all();

        $profile = $this->database->table('core_tenant_profiles')->where('tenant_id', $tenantId)->first();
        $records = array_values($members);

        if ($profile instanceof stdClass) {
            $records[] = [
                'record' => 'profile',
                'legal_name' => (string) $profile->legal_name,
                'tax_number' => $profile->tax_number === null ? null : (string) $profile->tax_number,
                'contact_name' => (string) $profile->contact_name,
                'contact_email' => (string) $profile->contact_email,
                'contact_phone' => $profile->contact_phone === null ? null : (string) $profile->contact_phone,
            ];
        }

        return new PersonalDataExport('core', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $deleted = $this->database->table('core_notifications')->where('tenant_id', $tenantId)->delete()
            + $this->database->table('core_tenant_invitations')->where('tenant_id', $tenantId)->delete()
            + $this->database->table('core_onboarding_steps')->where('tenant_id', $tenantId)->delete()
            + $this->database->table('core_model_has_roles')->where('tenant_id', $tenantId)->delete()
            + $this->database->table('core_tenant_user')->where('tenant_id', $tenantId)->delete();

        $anonymized = $this->database->table('core_tenant_profiles')->where('tenant_id', $tenantId)->update([
            'contact_name' => '[deleted]',
            'contact_email' => 'deleted-'.$tenantId.'@invalid.example',
            'invoice_notification_email' => 'deleted-'.$tenantId.'@invalid.example',
            'contact_phone' => null,
        ]);

        $this->database->table('tenants')->where('id', $tenantId)->update(['secrets' => null]);

        return new ErasureOutcome('core', anonymized: $anonymized, deleted: $deleted);
    }
}
