<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ConfiguredPlatformAdministration implements PlatformAdministration
{
    public function __construct(private ConfigRepository $config) {}

    public function isAdministrator(Authenticatable $administrator): bool
    {
        if (! $administrator instanceof User || $administrator->email_verified_at === null) {
            return false;
        }

        $admins = $this->config->get('platform.admins');
        $admins = is_array($admins) ? $admins : [];

        return in_array(mb_strtolower((string) $administrator->email), $admins, true);
    }
}
