<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface PersonalDataSubjectRights
{
    /**
     * @return list<PersonalDataExport>
     */
    public function export(PersonalDataSubject $subject, ?int $requestId = null): array;

    /**
     * @return list<ErasureOutcome>
     */
    public function erase(PersonalDataSubject $subject, ?int $requestId = null): array;

    public function supports(string $subjectType): bool;

    public function subjectExists(PersonalDataSubject $subject): bool;
}
