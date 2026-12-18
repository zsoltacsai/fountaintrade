<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $document_id
 * @property string $country_code
 * @property TaxReportingState $status
 * @property TaxReportingState|null $resume_status
 * @property int $attempts
 * @property int $checks
 * @property CarbonImmutable $due_at
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $last_attempt_at
 * @property CarbonImmutable|null $first_sent_at
 * @property CarbonImmutable|null $accepted_at
 * @property string|null $last_outcome_code
 * @property list<string>|null $message_codes
 * @property string|null $external_reference
 * @property int|null $depends_on_report_id
 * @property int $resubmissions
 * @property CarbonImmutable|null $last_resubmitted_at
 * @property CarbonImmutable $updated_at
 */
final class OwnTaxReport extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_own_tax_reports';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => TaxReportingState::class,
            'resume_status' => TaxReportingState::class,
            'due_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime',
            'first_sent_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'last_resubmitted_at' => 'immutable_datetime',
            'message_codes' => 'array',
        ];
    }
}
