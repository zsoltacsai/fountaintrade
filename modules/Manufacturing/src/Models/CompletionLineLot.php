<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $completion_line_id
 * @property string $lot_number
 * @property Carbon|null $expires_on
 * @property string $quantity
 */
#[Fillable(['completion_line_id', 'lot_number', 'expires_on', 'quantity'])]
final class CompletionLineLot extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'manufacturing_completion_line_lots';

    protected static function booted(): void
    {
        self::updating(static fn (): bool => false);
        self::deleting(static fn (): bool => false);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completion_line_id' => 'integer',
            'expires_on' => 'date',
            'quantity' => 'decimal:3',
        ];
    }
}
