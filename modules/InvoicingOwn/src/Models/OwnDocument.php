<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $invoice_id
 * @property int $series_id
 * @property int $sequence_number
 * @property string $document_number
 * @property string $operation_key
 * @property string $type
 * @property string $profile_country_code
 * @property string $profile_version
 * @property CarbonImmutable $issued_at
 * @property CarbonImmutable $invoice_date
 * @property string $currency_code
 * @property int $net_total
 * @property int $tax_total
 * @property int $gross_total
 * @property string $payload
 * @property string $payload_sha256
 * @property string|null $template_version
 * @property string|null $renderer
 * @property string|null $renderer_version
 * @property string|null $appearance
 * @property int|null $original_document_id
 * @property int|null $modification_index
 */
final class OwnDocument extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'invoicing_own_documents';

    protected $guarded = [];

    /** @return Attribute<int, int> */
    protected function netTotal(): Attribute
    {
        return WideMoneyAttribute::for('net_minor', 'net_total');
    }

    /** @return Attribute<int, int> */
    protected function taxTotal(): Attribute
    {
        return WideMoneyAttribute::for('tax_minor', 'tax_total');
    }

    /** @return Attribute<int, int> */
    protected function grossTotal(): Attribute
    {
        return WideMoneyAttribute::for('gross_minor', 'gross_total');
    }

    protected static function booted(): void
    {
        self::saving(static function (self $document): void {
            if ($document->exists) {
                throw new LogicException('An issued own document is immutable.');
            }
        });

        self::deleting(static function (): never {
            throw new LogicException('An issued own document is immutable.');
        });
    }

    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'invoice_date' => 'immutable_date',
            'fulfillment_date' => 'immutable_date',
            'due_date' => 'immutable_date',
        ];
    }
}
