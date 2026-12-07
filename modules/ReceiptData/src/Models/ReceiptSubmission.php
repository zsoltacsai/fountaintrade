<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionData;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property Carbon $applicable_date
 * @property NavEnvironment $environment
 * @property string $currency_code
 * @property string $serial_number
 * @property array<string, mixed> $payload
 * @property string $payload_hash
 * @property ReceiptSubmissionStatus $status
 * @property int $attempts
 * @property bool $outcome_uncertain
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $last_attempt_at
 * @property string|null $last_request_id
 * @property string|null $nav_receipt_id
 * @property string|null $error_code
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $requested_by
 * @property bool $allow_open_day
 */
#[Fillable([
    'applicable_date',
    'environment',
    'currency_code',
    'serial_number',
    'payload',
    'payload_hash',
    'status',
    'attempts',
    'outcome_uncertain',
    'next_attempt_at',
    'locked_until',
    'last_attempt_at',
    'last_request_id',
    'nav_receipt_id',
    'error_code',
    'submitted_at',
    'requested_by',
    'allow_open_day',
])]
#[Hidden(['payload'])]
final class ReceiptSubmission extends Model
{
    use BelongsToTenant;

    protected $table = 'receipt_data_submissions';

    protected function casts(): array
    {
        return [
            'applicable_date' => 'date',
            'environment' => NavEnvironment::class,
            'payload' => 'array',
            'status' => ReceiptSubmissionStatus::class,
            'attempts' => 'integer',
            'outcome_uncertain' => 'boolean',
            'next_attempt_at' => 'immutable_datetime',
            'locked_until' => 'immutable_datetime',
            'last_attempt_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'requested_by' => 'integer',
            'allow_open_day' => 'boolean',
        ];
    }

    public function toData(): ReceiptSubmissionData
    {
        $payload = $this->payload;

        return new ReceiptSubmissionData(
            id: $this->id,
            applicableDate: CarbonImmutable::createFromFormat('!Y-m-d', $this->applicable_date->format('Y-m-d'), 'Europe/Budapest')
                ?: throw new \LogicException('Stored receipt submission date is malformed.'),
            currencyCode: $this->currency_code,
            serialNumber: $this->serial_number,
            environment: $this->environment,
            status: $this->status,
            attempts: $this->attempts,
            saleDocumentCount: (int) ($payload['sale_document_count'] ?? 0),
            modifyingDocumentCount: (int) ($payload['modifying_document_count'] ?? 0),
            totalGrossMinor: (int) ($payload['total_minor'] ?? 0),
            navReceiptId: $this->nav_receipt_id,
            errorCode: $this->error_code,
            nextAttemptAt: $this->next_attempt_at,
            submittedAt: $this->submitted_at,
        );
    }
}
