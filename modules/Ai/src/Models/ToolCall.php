<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $surface
 * @property string|null $token_key_id
 * @property int|null $conversation_id
 * @property string $tool
 * @property string|null $risk
 * @property string $arguments_hash
 * @property string $outcome
 * @property string|null $reason
 * @property int $rows_returned
 * @property int $duration_ms
 * @property string $request_id
 * @property CarbonImmutable $occurred_at
 */
final class ToolCall extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'ai_tool_calls';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(static function (): never {
            throw new LogicException('The tool call log is insert-only.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rows_returned' => 'integer',
            'duration_ms' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
