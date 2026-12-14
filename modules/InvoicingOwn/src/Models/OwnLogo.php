<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $sha256
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property string $contents
 */
final class OwnLogo extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'invoicing_own_logos';

    protected $guarded = [];

    protected $hidden = ['contents'];

    protected static function booted(): void
    {
        self::saving(static function (self $logo): void {
            if ($logo->exists) {
                throw new LogicException('A stored logo is immutable.');
            }
        });
    }
}
