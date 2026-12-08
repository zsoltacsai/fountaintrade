<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface TenantPersonalDataSource
{
    public const string SOURCE_TAG = 'core.privacy.tenant-sources';

    public function collectForTenant(int $tenantId): PersonalDataExport;
}
