<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Pos\Contracts\SaleLineData;
use Illuminate\Support\Facades\Mail;

final readonly class ReceiptEmailer
{
    public const string FLAG = 'pos.receipt-email';

    public function __construct(
        private ReceiptService $receipts,
        private IntlFormatter $intl,
        private TenantTimezone $timezones,
        private FeatureFlags $features,
        private AuditLog $audit,
    ) {}

    public function enabled(): bool
    {
        return $this->features->active(self::FLAG);
    }

    public function sendForSale(int $saleId, string $address, ?int $actorId, string $source, ?string $locale = null): bool
    {
        $receipt = $this->receipts->forSale($saleId);

        if ($receipt === null) {
            return false;
        }

        $this->send($receipt, $address, $actorId, $source, $locale);

        return true;
    }

    public function sendIfRequested(int $saleId, mixed $address, ?int $actorId, string $source, ?string $locale = null): void
    {
        if (! is_string($address) || $address === '' || ! $this->enabled()) {
            return;
        }

        $this->sendForSale($saleId, $address, $actorId, $source, $locale);
    }

    private function send(ReceiptData $receipt, string $address, ?int $actorId, string $source, ?string $locale): void
    {
        $sale = $receipt->sale;
        $locale ??= app()->getLocale();
        $money = static fn (int $amount): string => Money::ofMinor($amount, $sale->currencyCode)->format($locale);
        $intl = $this->intl;

        Mail::to($address)->locale($locale)->queue(new ReceiptMail(
            merchantName: $receipt->merchant['company_name'] ?? $receipt->merchant['name'],
            receiptNumber: (string) ($sale->receiptNumber ?? $sale->id),
            completedAt: $this->intl->formatDateTime($sale->completedAt, $locale, $this->timezones->forTenant($sale->tenantId)),
            lines: array_map(static fn (SaleLineData $line): array => [
                'name' => $line->description,
                'quantity' => $intl->formatQuantity($line->quantity, $locale),
                'total' => $money($line->grossTotal),
            ], $sale->lines),
            totals: [
                'net' => $money($sale->netTotal),
                'vat' => $money($sale->vatTotal),
                'payable' => $money($sale->grossTotal + $sale->roundingTotal),
                'rounding' => $sale->roundingTotal === 0 ? null : $money($sale->roundingTotal),
            ],
            receiptUrl: $receipt->receiptUrl,
            documentKind: $receipt->documentKind,
        )->afterCommit());

        $this->audit->record(new AuditEntry(
            action: 'pos.receipt.emailed',
            tenantId: $sale->tenantId,
            actorId: $actorId,
            subjectType: 'pos_sale',
            subjectId: $sale->id,
            context: ['recipient' => self::mask($address), 'source' => $source],
            occurredAt: now()->toImmutable(),
        ));
    }

    public static function mask(string $address): string
    {
        $at = strrpos($address, '@');

        if ($at === false || $at < 1) {
            return '***';
        }

        return substr($address, 0, 1).'***'.substr($address, $at);
    }
}
