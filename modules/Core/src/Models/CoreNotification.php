<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Notifications\DatabaseNotification;

final class CoreNotification extends DatabaseNotification
{
    use BelongsToTenant;

    protected $table = 'core_notifications';
}
