<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $nav_transaction_id
 * @property int $index
 * @property string $invoice_number
 * @property string $invoice_operation
 * @property string|null $invoice_status
 * @property string|null $result
 * @property list<array{level: string, code: string|null, tag: string|null, line: int|null}>|null $messages
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['nav_transaction_id', 'index', 'invoice_number', 'invoice_operation', 'invoice_status', 'result', 'messages'])]
final class NavTransactionItem extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicinghu_nav_transaction_items';

    /**
     * @return BelongsTo<NavTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(NavTransaction::class, 'nav_transaction_id');
    }

    protected function casts(): array
    {
        return [
            'index' => 'integer',
            'messages' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
