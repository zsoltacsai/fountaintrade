<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property mixed $value
 * @property int|null $updated_by
 */
#[Fillable(['key', 'value', 'updated_by'])]
final class PlatformSetting extends Model
{
    protected $table = 'billing_platform_settings';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
