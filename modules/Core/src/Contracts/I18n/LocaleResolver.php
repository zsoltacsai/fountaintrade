<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

use Illuminate\Http\Request;

interface LocaleResolver
{
    public function resolve(Request $request): string;

    public function forTenant(string $tenantId): ?string;
}
