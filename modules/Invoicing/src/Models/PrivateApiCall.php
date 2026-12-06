<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $grant_id
 * @property int $token_id
 * @property string $key_id
 * @property string $method
 * @property string $route
 * @property int $status
 * @property string|null $error_code
 * @property int|null $invoice_id
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string $request_id
 * @property int $duration_ms
 * @property bool $replayed
 * @property CarbonImmutable $occurred_at
 */
#[Fillable([
    'tenant_id',
    'grant_id',
    'token_id',
    'key_id',
    'method',
    'route',
    'status',
    'error_code',
    'invoice_id',
    'ip',
    'user_agent',
    'request_id',
    'duration_ms',
    'replayed',
    'occurred_at',
])]
final class PrivateApiCall extends Model
{
    public $timestamps = false;

    protected $table = 'invoicing_api_calls';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'duration_ms' => 'integer',
            'replayed' => 'boolean',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
