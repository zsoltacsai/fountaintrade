<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $document_id
 * @property string $sha256
 * @property string $sha3_512
 * @property int $bytes
 * @property CarbonImmutable $rendered_at
 * @property string $renderer
 * @property string $renderer_version
 */
final class OwnDocumentFile extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'invoicing_own_document_files';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::creating(static function (self $file): void {
            if (! OwnDocument::query()->whereKey($file->document_id)->exists()) {
                throw new LogicException('Missing own document for this tenant.');
            }
        });

        self::saving(static function (self $file): void {
            if ($file->exists) {
                throw new LogicException('A stored own document file is immutable.');
            }
        });

        self::deleting(static function (): never {
            throw new LogicException('A stored own document file is immutable.');
        });
    }

    protected function casts(): array
    {
        return ['rendered_at' => 'immutable_datetime'];
    }
}
