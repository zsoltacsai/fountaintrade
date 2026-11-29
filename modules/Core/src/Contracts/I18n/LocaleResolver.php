<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\I18n;

use Illuminate\Http\Request;

interface LocaleResolver
{
    public function resolve(Request $request): string;

    /**
     * Returns the supported locale of the given tenant (its `settings.locale`, then its country's default locale), or null.
     * No tenant context or authorization check is performed: the caller is responsible for passing a tenant it is entitled to act for.
     */
    public function forTenant(string $tenantId): ?string;
}
