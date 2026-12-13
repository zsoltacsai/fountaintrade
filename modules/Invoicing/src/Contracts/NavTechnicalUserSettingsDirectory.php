<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use SensitiveParameter;

interface NavTechnicalUserSettingsDirectory
{
    public function credentials(NavEnvironment $environment = NavEnvironment::Test): ?NavTechnicalUserCredentials;

    /** @param array<string, string> $values */
    public function save(#[SensitiveParameter] array $values, NavEnvironment $environment = NavEnvironment::Test): NavTechnicalUserCredentials;

    public function rotation(NavEnvironment $environment = NavEnvironment::Test): ?NavCredentialsRotation;

    public function markVerified(NavEnvironment $environment = NavEnvironment::Test): void;
}
