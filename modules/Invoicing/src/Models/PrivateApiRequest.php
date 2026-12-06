<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $client_key
 * @property string $operation
 * @property string $idempotency_key
 * @property string|null $external_reference
 * @property string $request_hash
 * @property int|null $invoice_id
 * @property int|null $response_status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'tenant_id',
    'client_key',
    'operation',
    'idempotency_key',
    'external_reference',
    'request_hash',
    'invoice_id',
    'response_status',
])]
final class PrivateApiRequest extends Model
{
    public const string CREATE = 'create';

    public const string ISSUE = 'issue';

    protected $table = 'invoicing_api_requests';
}
