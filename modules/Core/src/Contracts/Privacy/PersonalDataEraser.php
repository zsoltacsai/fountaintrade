<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PersonalDataEraser
{
    public const string TAG = 'core.privacy.data-erasers';

    public function supports(string $subjectType): bool;

    public function priority(): int;

    public function erase(PersonalDataSubject $subject): ErasureOutcome;
}
