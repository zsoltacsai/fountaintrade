<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface TenantDataEraser
{
    public const string ERASER_TAG = 'core.privacy.tenant-erasers';

    public function priority(): int;

    public function eraseTenant(int $tenantId): ErasureOutcome;
}
