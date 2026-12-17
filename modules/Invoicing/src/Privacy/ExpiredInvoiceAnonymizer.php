<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Invoicing\Invoices\PlatformInvoiceRetention;
use Illuminate\Database\DatabaseManager;

final readonly class ExpiredInvoiceAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'invoicing.invoices';

    public const string MARKER = '[anonymized]';

    private const int CHUNK = 1000;

    public function __construct(
        private DatabaseManager $database,
        private PlatformInvoiceRetention $platformRetention,
    ) {}

    public function ruleId(): string
    {
        return self::RULE_ID;
    }

    public function anonymizeBefore(int $tenantId, CarbonImmutable $recordedBefore): ErasureOutcome
    {
        $anonymized = 0;

        if ($this->platformRetention->appliesTo($tenantId)) {
            $platformCutoff = $this->platformRetention->expiredBefore(CarbonImmutable::now());
            $recordedBefore = $platformCutoff->lessThan($recordedBefore) ? $platformCutoff : $recordedBefore;
        }

        do {
            $ids = $this->database->table('invoicing_invoices')
                ->where('tenant_id', $tenantId)
                ->where('buyer_name', '<>', self::MARKER)
                ->whereRaw('COALESCE(invoice_date, DATE(created_at)) < ?', [$recordedBefore->toDateString()])
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $anonymized += $this->database->table('invoicing_invoices')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $ids)
                ->update([
                    'buyer_name' => self::MARKER,
                    'buyer_tax_number' => null,
                    'buyer_postal_code' => null,
                    'buyer_city' => null,
                    'buyer_state' => null,
                    'buyer_address_line' => null,
                    'buyer_street' => null,
                    'buyer_house_number' => null,
                    'buyer_email' => null,
                    'buyer_eu_vat_number' => null,
                    'note' => null,
                    'actor_id' => null,
                ]);
        } while (count($ids) === self::CHUNK);

        return new ErasureOutcome('invoicing_invoices', anonymized: $anonymized);
    }
}
