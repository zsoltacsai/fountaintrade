<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $environment
 * @property array<string, string> $credentials
 * @property int $revision
 * @property int|null $saved_by
 * @property CarbonImmutable|null $last_attempt_at
 * @property string|null $last_attempt_code
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['environment', 'credentials', 'revision', 'saved_by', 'last_attempt_at', 'last_attempt_code'])]
#[Hidden(['credentials'])]
final class NavPendingCredential extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_hu_nav_pending_credentials';

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'last_attempt_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
