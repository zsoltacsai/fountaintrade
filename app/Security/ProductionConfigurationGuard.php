<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Contracts\Foundation\Application;

final class ProductionConfigurationGuard
{
    /** @var list<string> */
    public const array ALLOWED_SAME_SITE = ['lax', 'strict'];

    public static function check(Application $app): void
    {
        if (! $app->environment('production')) {
            return;
        }

        if (config('app.debug') === true) {
            throw InsecureConfiguration::because('APP_DEBUG must be false.');
        }

        if (config('session.secure') !== true) {
            throw InsecureConfiguration::because('SESSION_SECURE_COOKIE must be true.');
        }

        if (! in_array(strtolower((string) config('session.same_site')), self::ALLOWED_SAME_SITE, true)) {
            throw InsecureConfiguration::because('SESSION_SAME_SITE must be lax or strict.');
        }
    }
}
