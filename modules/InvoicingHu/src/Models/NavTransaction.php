<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $environment
 * @property string $operation
 * @property string $request_id
 * @property string|null $transaction_id
 * @property string $status
 * @property string $payload_sha256
 * @property string $payload_path
 * @property CarbonImmutable|null $sent_at
 * @property int $attempts
 * @property string|null $last_error_code
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['environment', 'operation', 'request_id', 'transaction_id', 'status', 'payload_sha256', 'payload_path', 'sent_at', 'attempts', 'last_error_code'])]
final class NavTransaction extends Model
{
    use BelongsToTenant;

    public const string PREPARED = 'prepared';

    public const string SENT = 'sent';

    public const string UNKNOWN = 'unknown';

    public const string FAILED = 'failed';

    public const string DONE = 'done';

    public const string ABORTED = 'aborted';

    public const string SUPERSEDED = 'superseded';

    protected $table = 'invoicinghu_nav_transactions';

    /**
     * @return HasMany<NavTransactionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(NavTransactionItem::class, 'nav_transaction_id');
    }

    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
            'attempts' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
