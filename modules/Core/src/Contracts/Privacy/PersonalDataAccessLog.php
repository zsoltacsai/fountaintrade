<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PersonalDataAccessLog
{
    public const string ACTION_PREFIX = 'privacy.access.';

    public function record(PersonalDataAccess $access): void;
}
