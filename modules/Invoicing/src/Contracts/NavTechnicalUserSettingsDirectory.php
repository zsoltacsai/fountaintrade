<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use SensitiveParameter;

interface NavTechnicalUserSettingsDirectory
{
    public function credentials(): ?NavTechnicalUserCredentials;

    /** @param array<string, string> $values */
    public function save(#[SensitiveParameter] array $values): NavTechnicalUserCredentials;
}
