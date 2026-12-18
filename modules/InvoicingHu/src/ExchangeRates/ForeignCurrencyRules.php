<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

use Brick\Math\BigDecimal;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\ProfileViolation;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use Illuminate\Support\Facades\DB;

final readonly class ForeignCurrencyRules
{
    public function __construct(private FeatureFlags $features) {}

    /**
     * @return list<ProfileViolation>
     */
    public function violations(DocumentDraft $draft): array
    {
        if (! in_array($draft->currencyCode, HungarianExchangeRateResolver::currencies(), true)) {
            return [new ProfileViolation('currency_code', 'foreign_currency_not_supported')];
        }

        if (! $this->features->active(ExchangeRateSettings::FLAG, new FeatureContext($draft->tenantId))) {
            return [new ProfileViolation('currency_code', 'foreign_currency_flag_disabled')];
        }

        $violations = $this->structuralViolations($draft);
        $rate = $draft->exchangeRate;

        if ($rate !== null && $draft->type === InvoiceType::Normal && $violations === [] && ! $this->basisMatches($draft->tenantId, $this->isOfficial($rate->source) ? $rate->source : ExchangeRateBasis::Manual->value)) {
            $violations[] = new ProfileViolation('exchange_rate_source', 'basis_not_declared');
        }

        return $violations;
    }

    /**
     * @return list<ProfileViolation>
     */
    public function structuralViolations(DocumentDraft $draft): array
    {
        if (! in_array($draft->currencyCode, HungarianExchangeRateResolver::currencies(), true)) {
            return [new ProfileViolation('currency_code', 'foreign_currency_not_supported')];
        }

        $rate = $draft->exchangeRate;

        if ($rate === null) {
            return [new ProfileViolation('exchange_rate', 'required')];
        }

        $violations = [];

        if (preg_match('/^\d{1,8}(\.\d{1,6})?$/', $rate->rate) !== 1 || BigDecimal::of($rate->rate)->isLessThanOrEqualTo(0)) {
            $violations[] = new ProfileViolation('exchange_rate', 'invalid');
        }

        if (! $this->isOfficial($rate->source) && ! str_starts_with($rate->source, HungarianExchangeRateResolver::MANUAL_PREFIX)) {
            $violations[] = new ProfileViolation('exchange_rate_source', 'invalid');
        }

        return $violations;
    }

    private function isOfficial(string $source): bool
    {
        return in_array($source, [ExchangeRateBasis::Mnb->value, ExchangeRateBasis::Ecb->value], true);
    }

    private function basisMatches(int $tenantId, string $basis): bool
    {
        $declared = DB::table('invoicinghu_exchange_rate_settings')->where('tenant_id', $tenantId)->value('basis');

        return $declared === $basis;
    }
}
