<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PersonalDataSource
{
    public const string TAG = 'core.privacy.data-sources';

    public function supports(string $subjectType): bool;

    public function exists(PersonalDataSubject $subject): bool;

    public function collect(PersonalDataSubject $subject): PersonalDataExport;
}
