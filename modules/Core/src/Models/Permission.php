<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 */
final class Permission extends SpatiePermission {}
