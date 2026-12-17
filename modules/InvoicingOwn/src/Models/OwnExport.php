<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $type
 * @property string $status
 * @property int|null $requested_by
 * @property string $range_kind
 * @property string $range_from
 * @property string $range_to
 * @property int|null $series_id
 * @property int $document_count
 * @property int $failed_count
 * @property string|null $file_path
 * @property string|null $file_sha256
 * @property int|null $file_bytes
 * @property string|null $error_code
 * @property bool|null $include_private_buyer_data
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $expires_at
 */
final class OwnExport extends Model
{
    use BelongsToTenant;

    public const string TYPE_TAX_AUDIT = 'tax_audit';

    public const string TYPE_PDF_BUNDLE = 'pdf_bundle';

    public const string QUEUED = 'queued';

    public const string RUNNING = 'running';

    public const string READY = 'ready';

    public const string FAILED = 'failed';

    public const string EXPIRED = 'expired';

    public const UPDATED_AT = null;

    protected $table = 'invoicing_own_exports';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'include_private_buyer_data' => 'boolean',
            'created_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
