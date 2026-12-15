<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\InvoicingOwn\Branding\Branding;

final class OwnDocumentPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function body(DocumentDraft $draft, InvoiceCountryProfile $profile, Branding $branding, InvoiceAppearance $appearance): array
    {
        $template = $profile->template();

        return [
            'template' => ['id' => $template->identifier, 'version' => $template->version, 'label_keys' => $template->labelKeys],
            'appearance' => $appearance->value,
            'branding' => $branding->snapshot(),
            'profile' => ['country' => $profile->countryCode(), 'version' => $profile->version(), 'assurance' => $profile->assurance()->value],
            'type' => $draft->type->value,
            'seller' => get_object_vars($draft->seller),
            'buyer' => self::buyer($draft),
            'currency' => $draft->currencyCode,
            'totals' => ['net' => $draft->netTotal, 'tax' => $draft->vatTotal, 'gross' => $draft->grossTotal],
            'lines' => array_map(static fn (InvoiceLineData $line): array => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'unit_price_net' => $line->unitPriceNet,
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'vat_rate_code' => $line->vatRateCode,
                'vat_treatment' => $line->vatTreatment->value,
                'net' => $line->netTotal,
                'tax' => $line->vatTotal,
                'gross' => $line->grossTotal,
            ], $draft->lines),
            'vat_summary' => array_map(static fn ($line): array => [
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'vat_rate_code' => $line->vatRateCode,
                'net' => $line->netTotal,
                'tax' => $line->vatTotal,
                'gross' => $line->grossTotal,
            ], $draft->vatSummary),
            'dates' => [
                'fulfillment' => $draft->fulfillmentDate?->toDateString(),
                'due' => $draft->dueDate?->toDateString(),
            ],
            'payment_method' => $draft->paymentMethod,
            'language' => $draft->languageCode,
            'note' => $draft->note,
            'cash_accounting' => $draft->cashAccounting,
            'legal_texts' => array_map(static fn ($text): array => [
                'key' => $text->translationKey,
                'parameters' => $text->parameters,
                'reference' => $text->legalReference,
            ], $profile->legalTexts($draft)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function buyer(DocumentDraft $draft): array
    {
        $buyer = $draft->buyer;

        return [
            'name' => $buyer->name,
            'tax_number' => $buyer->taxNumber,
            'eu_vat_number' => $buyer->euVatNumber,
            'taxpayer_status' => $buyer->taxpayerStatus?->value,
            'country' => $buyer->countryCode,
            'postal_code' => $buyer->postalCode,
            'city' => $buyer->city,
            'address_line' => $buyer->addressLine,
            'street' => $buyer->street,
            'house_number' => $buyer->houseNumber,
        ];
    }
}
