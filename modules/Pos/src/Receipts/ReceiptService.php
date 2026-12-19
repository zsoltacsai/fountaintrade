<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Models\SaleReturn;
use FountainTrade\Pos\Settings\PosSettings;

final readonly class ReceiptService
{
    public function __construct(
        private TenantDirectory $tenants,
        private ManagesTenantContext $tenantContext,
        private LocationDirectory $locations,
        private PosSettings $settings,
    ) {}

    public function forSale(int $saleId): ?ReceiptData
    {
        $sale = Sale::query()->with(['lines', 'returns.lines'])->find($saleId);

        if (! $sale instanceof Sale) {
            return null;
        }

        return $this->build($sale);
    }

    public function byToken(string $token): ?ReceiptData
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $sale = Sale::withoutTenantScope()
            ->where('receipt_token', $token)
            ->first();

        if (! $sale instanceof Sale) {
            return null;
        }

        return $this->tenantContext->runAs((string) $sale->tenant_id, function () use ($sale): ?ReceiptData {
            $sale->load(['lines', 'returns.lines']);

            return $this->build($sale);
        });
    }

    private function build(Sale $sale): ?ReceiptData
    {
        $token = $sale->receipt_token;

        if (! is_string($token) || $token === '') {
            return null;
        }

        $tenant = $this->tenants->find($sale->tenant_id);

        if ($tenant === null) {
            return null;
        }

        $location = $this->locations->find($sale->location_id);
        $addressParts = array_values(array_filter([
            $location?->postalCode,
            $location?->city,
            $location?->addressLine1,
            $location?->addressLine2,
        ], static fn (?string $part): bool => is_string($part) && trim($part) !== ''));

        $saleData = $sale->toData();
        $vatGroups = [];

        foreach ($saleData->lines as $line) {
            $rate = $line->vatRateBasisPoints;
            $vatGroups[$rate] ??= ['vat_rate_bp' => $rate, 'net' => 0, 'vat' => 0, 'gross' => 0];
            $vatGroups[$rate]['net'] += $line->netTotal;
            $vatGroups[$rate]['vat'] += $line->vatTotal;
            $vatGroups[$rate]['gross'] += $line->grossTotal;
        }

        krsort($vatGroups);

        $returns = array_values($sale->returns
            ->map(static fn (SaleReturn $return): SaleReturnData => $return->toData())
            ->all());

        $returnedNet = 0;
        $returnedVat = 0;
        $returnedGross = 0;

        foreach ($returns as $return) {
            $returnedNet += $return->netTotal;
            $returnedVat += $return->vatTotal;
            $returnedGross += $return->grossTotal;
        }

        $receiptUrl = route('pos.receipt.public', ['token' => $token]);

        return new ReceiptData(
            sale: $saleData,
            receiptToken: $token,
            receiptUrl: $receiptUrl,
            qrDataUri: $this->qrDataUri($receiptUrl),
            merchant: [
                'name' => $tenant->summary->name,
                'company_name' => $tenant->companyName,
                'tax_number' => $tenant->taxNumber,
            ],
            location: [
                'id' => $sale->location_id,
                'name' => $location === null ? '#'.$sale->location_id : $location->name,
                'code' => $location === null ? '' : $location->code,
                'address' => $addressParts === [] ? null : implode(', ', $addressParts),
            ],
            vatBreakdown: array_values($vatGroups),
            returns: $returns,
            returnedNetTotal: $returnedNet,
            returnedVatTotal: $returnedVat,
            returnedGrossTotal: $returnedGross,
            documentKind: $this->settings->documentKind(),
        );
    }

    private function qrDataUri(string $url): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(192, 1),
            new SvgImageBackEnd,
        );

        $svg = (new Writer($renderer))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
