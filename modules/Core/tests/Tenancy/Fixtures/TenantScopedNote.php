<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy\Fixtures;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $category_id
 * @property string $title
 */
#[Fillable(['title', 'category_id'])]
final class TenantScopedNote extends Model
{
    use BelongsToTenant;

    protected $table = 'core_test_tenant_notes';
}
