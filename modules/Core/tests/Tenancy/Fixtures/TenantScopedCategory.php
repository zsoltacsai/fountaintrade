<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy\Fixtures;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 */
#[Fillable(['name'])]
final class TenantScopedCategory extends Model
{
    use BelongsToTenant;

    protected $table = 'core_test_tenant_categories';
}
