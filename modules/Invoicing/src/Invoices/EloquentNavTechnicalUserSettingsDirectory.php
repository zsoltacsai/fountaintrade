<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\NavCredentialsRotation;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\Invoicing\Models\NavProductionCredential;
use FountainTrade\Invoicing\Models\NavTechnicalUserSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use SensitiveParameter;

final readonly class EloquentNavTechnicalUserSettingsDirectory implements NavTechnicalUserSettingsDirectory
{
    public function credentials(NavEnvironment $environment = NavEnvironment::Test): ?NavTechnicalUserCredentials
    {
        $values = $this->query($environment)->value('credentials');

        return is_array($values) ? new NavTechnicalUserCredentials($values) : null;
    }

    public function save(#[SensitiveParameter] array $values, NavEnvironment $environment = NavEnvironment::Test): NavTechnicalUserCredentials
    {
        $setting = $this->query($environment)->firstOrNew();
        $previous = $setting->credentials ?? [];
        $merged = [...$previous, ...$values];
        $changes = $this->changes($previous, $merged);

        if ($changes === null) {
            $setting->forceFill(['credentials' => $merged])->save();

            return new NavTechnicalUserCredentials($merged);
        }

        $setting->forceFill(['credentials' => $merged, 'credentials_changed_at' => CarbonImmutable::now()])->save();
        $this->recordChange($setting->tenant_id, $environment, $changes);

        return new NavTechnicalUserCredentials($merged);
    }

    public function rotation(NavEnvironment $environment = NavEnvironment::Test): ?NavCredentialsRotation
    {
        $setting = $this->query($environment)->first();

        if ($setting === null) {
            return null;
        }

        return new NavCredentialsRotation(
            $setting->credentials_changed_at === null ? null : CarbonImmutable::instance($setting->credentials_changed_at),
            $setting->credentials_verified_at === null ? null : CarbonImmutable::instance($setting->credentials_verified_at),
        );
    }

    public function markVerified(NavEnvironment $environment = NavEnvironment::Test): void
    {
        $setting = $this->query($environment)->first();

        if ($setting === null) {
            return;
        }

        $setting->forceFill(['credentials_verified_at' => CarbonImmutable::now()])->save();
    }

    /**
     * @return Builder<NavTechnicalUserSetting>|Builder<NavProductionCredential>
     */
    private function query(NavEnvironment $environment): Builder
    {
        return match ($environment) {
            NavEnvironment::Test => NavTechnicalUserSetting::query(),
            NavEnvironment::Production => NavProductionCredential::query(),
        };
    }

    /**
     * @param  array<string, string>  $previous
     * @param  array<string, string>  $current
     * @return array{set: list<string>, changed: list<string>, removed: list<string>}|null
     */
    private function changes(#[SensitiveParameter] array $previous, #[SensitiveParameter] array $current): ?array
    {
        $set = [];
        $changed = [];
        $removed = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $before = $previous[$field] ?? '';
            $after = $current[$field] ?? '';

            if ($before === $after) {
                continue;
            }

            if ($before === '') {
                $set[] = $field;
            } elseif ($after === '') {
                $removed[] = $field;
            } else {
                $changed[] = $field;
            }
        }

        if ($set === [] && $changed === [] && $removed === []) {
            return null;
        }

        return ['set' => $set, 'changed' => $changed, 'removed' => $removed];
    }

    /**
     * @param  array{set: list<string>, changed: list<string>, removed: list<string>}  $changes
     */
    private function recordChange(int $tenantId, NavEnvironment $environment, array $changes): void
    {
        $actorId = Auth::id();

        Event::dispatch(new NavTechnicalUserCredentialsChanged(
            tenantId: $tenantId,
            actorId: is_numeric($actorId) ? (int) $actorId : null,
            set: $changes['set'],
            changed: $changes['changed'],
            removed: $changes['removed'],
            occurredAt: CarbonImmutable::now(),
            environment: $environment->value,
        ));
    }
}
