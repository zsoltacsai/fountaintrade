<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

interface DpaAcceptances
{
    public const string SOURCE_REGISTRATION = 'registration';

    public const string SOURCE_SETTINGS = 'settings';

    public function currentVersion(): string;

    public function accept(int $tenantId, ?int $userId, string $locale, string $source): DpaAcceptance;

    public function current(int $tenantId): ?DpaAcceptance;

    public function isCurrent(int $tenantId): bool;

    /**
     * @return list<DpaAcceptance>
     */
    public function history(int $tenantId): array;
}
