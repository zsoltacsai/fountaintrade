<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use Illuminate\Database\DatabaseManager;

final readonly class ExpiredOrderAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'channels.orders';

    private const int CHUNK = 1000;

    public function __construct(private DatabaseManager $database) {}

    public function ruleId(): string
    {
        return self::RULE_ID;
    }

    public function anonymizeBefore(int $tenantId, CarbonImmutable $recordedBefore): ErasureOutcome
    {
        $cleared = 0;

        do {
            $ids = $this->database->table('channels_orders')
                ->where('tenant_id', $tenantId)
                ->where('placed_at', '<', $recordedBefore)
                ->where(static fn ($query) => $query->whereNotNull('buyer')->orWhereNotNull('buyer_note')->orWhereNotNull('reject_reason')->orWhereNotNull('approved_by')->orWhereNotNull('rejected_by')->orWhereNotNull('buyer_email_hash')->orWhereNotNull('customer_id'))
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $cleared += $this->database->table('channels_orders')->where('tenant_id', $tenantId)->whereIn('id', $ids)->update(['buyer' => null, 'buyer_note' => null, 'reject_reason' => null, 'approved_by' => null, 'rejected_by' => null, 'buyer_email_hash' => null, 'customer_id' => null]);
        } while (count($ids) === self::CHUNK);

        return new ErasureOutcome('channels_orders', anonymized: $cleared);
    }
}
