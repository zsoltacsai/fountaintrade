<?php

declare(strict_types=1);

namespace FountainTrade\Import\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $target
 * @property string $name
 * @property string $name_key
 * @property string $format
 * @property array{encoding?: string|null, delimiter?: string|null, header_row?: int, sheet?: string|null} $format_options
 * @property array<string, string> $mapping
 * @property array<string, mixed> $options
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['target', 'name', 'name_key', 'format', 'format_options', 'mapping', 'options', 'created_by'])]
final class ImportTemplate extends Model
{
    use BelongsToTenant;

    protected $table = 'import_templates';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format_options' => 'array',
            'mapping' => 'array',
            'options' => 'array',
        ];
    }
}
