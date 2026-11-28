<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Contracts\Foundation\Application;

final class ProductionConfigurationGuard
{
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
    }
}
