<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\Invoicing\Models\NavTechnicalUserSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use SensitiveParameter;

final readonly class EloquentNavTechnicalUserSettingsDirectory implements NavTechnicalUserSettingsDirectory
{
    private const array FIELDS = ['login', 'password', 'tax_number', 'signing_key', 'exchange_key'];

    public function credentials(): ?NavTechnicalUserCredentials
    {
        $values = NavTechnicalUserSetting::query()->value('credentials');

        return is_array($values) ? new NavTechnicalUserCredentials($values) : null;
    }

    public function save(#[SensitiveParameter] array $values): NavTechnicalUserCredentials
    {
        $setting = NavTechnicalUserSetting::query()->firstOrNew();
        $previous = $setting->credentials ?? [];
        $merged = [...$previous, ...$values];
        $setting->forceFill(['credentials' => $merged])->save();

        $this->recordChange($setting->tenant_id, $previous, $merged);

        return new NavTechnicalUserCredentials($merged);
    }

    /**
     * @param  array<string, string>  $previous
     * @param  array<string, string>  $current
     */
    private function recordChange(int $tenantId, #[SensitiveParameter] array $previous, #[SensitiveParameter] array $current): void
    {
        $set = [];
        $changed = [];
        $removed = [];

        foreach (self::FIELDS as $field) {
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
            return;
        }

        $actorId = Auth::id();

        Event::dispatch(new NavTechnicalUserCredentialsChanged(
            tenantId: $tenantId,
            actorId: is_numeric($actorId) ? (int) $actorId : null,
            set: $set,
            changed: $changed,
            removed: $removed,
            occurredAt: CarbonImmutable::now(),
        ));
    }
}
