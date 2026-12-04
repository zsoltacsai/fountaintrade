<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Models\NavTechnicalUserSetting;
use SensitiveParameter;

final readonly class EloquentNavTechnicalUserSettingsDirectory implements NavTechnicalUserSettingsDirectory
{
    public function credentials(): ?NavTechnicalUserCredentials
    {
        $values = NavTechnicalUserSetting::query()->value('credentials');

        return is_array($values) ? new NavTechnicalUserCredentials($values) : null;
    }

    public function save(#[SensitiveParameter] array $values): NavTechnicalUserCredentials
    {
        $setting = NavTechnicalUserSetting::query()->firstOrNew();
        $merged = [...($setting->credentials ?? []), ...$values];
        $setting->forceFill(['credentials' => $merged])->save();

        return new NavTechnicalUserCredentials($merged);
    }
}
