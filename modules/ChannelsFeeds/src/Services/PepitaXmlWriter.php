<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use XMLWriter;

final readonly class PepitaXmlWriter
{
    public const string NAMESPACE = 'https://pepita.hu/feed/1.0';

    public function __construct(
        private FeedItemStream $stream,
        private FeedItemFactory $items,
    ) {}

    public function writeFull(FeedProfile $profile): void
    {
        $stats = new FeedStreamStats;
        $xml = $this->open();

        foreach ($this->stream->entries($profile, $stats) as $entry) {
            if ($entry === null) {
                echo $xml->flush(true);

                continue;
            }

            $item = $this->items->makePepita($profile, $entry);

            if ($item !== null) {
                $this->fullProduct($xml, $item);
            }
        }

        $this->close($xml);

        FeedProfile::query()->withoutGlobalScopes()->whereKey($profile->id)->update([
            'full_fetched_at' => now(),
            'full_max_product_id' => $stats->maxProductId,
        ]);
    }

    public function writeStock(FeedProfile $profile): void
    {
        $xml = $this->open();
        $limit = $profile->full_max_product_id;

        foreach ($this->stream->entries($profile) as $entry) {
            if ($entry === null) {
                echo $xml->flush(true);

                continue;
            }

            if ($limit !== null && $entry->product->id > $limit) {
                continue;
            }

            $item = $this->items->makePepita($profile, $entry);

            if ($item !== null) {
                $this->stockProduct($xml, $item);
            }
        }

        $this->close($xml);
    }

    private function open(): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('Catalog');
        $xml->writeAttribute('xmlns', self::NAMESPACE);
        echo $xml->flush(true);

        return $xml;
    }

    private function close(XMLWriter $xml): void
    {
        $xml->endElement();
        $xml->endDocument();
        echo $xml->flush(true);
    }

    private function fullProduct(XMLWriter $xml, PepitaItem $item): void
    {
        $xml->startElement('Product');
        $xml->writeElement('Id', $item->id);
        $xml->writeElement('LastMod', (string) $item->lastModified);

        if ($item->gtin !== null) {
            $xml->writeElement('StructuredId', $item->gtin);
        }

        $xml->writeElement('ProductNumber', $item->productNumber);

        $xml->startElement('Descriptions');
        $xml->writeElement('Name', $item->name);
        $xml->writeElement('Description', $item->description);

        if ($item->brand !== null) {
            $xml->writeElement('Brand', $item->brand);
        }

        $xml->endElement();

        $xml->startElement('Prices');
        $xml->writeElement('Currency', $item->currency);
        $xml->writeElement('Price', $item->price);
        $xml->writeElement('VatPercent', $item->vatPercent);

        if ($item->discountedPrice !== null) {
            $xml->writeElement('DiscountedPrice', $item->discountedPrice);
        }
        $xml->endElement();

        $xml->startElement('Categories');

        foreach ($item->categories as $category) {
            $xml->startElement('Category');
            $xml->writeElement('Id', (string) $category['id']);
            $xml->writeElement('Name', $category['name']);
            $xml->endElement();
        }

        $xml->endElement();

        $xml->startElement('Photos');
        $xml->startElement('Photo');
        $xml->writeElement('Url', $item->imageUrl);
        $xml->writeElement('IsPrimary', 'true');
        $xml->endElement();

        foreach ($item->additionalPhotos as $photo) {
            $xml->startElement('Photo');
            $xml->writeElement('Url', $photo);
            $xml->writeElement('IsPrimary', 'false');
            $xml->endElement();
        }

        $xml->endElement();

        $xml->writeElement('ProductUrl', $item->productUrl);
        $this->availability($xml, $item);
        $xml->endElement();
    }

    private function stockProduct(XMLWriter $xml, PepitaItem $item): void
    {
        $xml->startElement('Product');
        $xml->writeElement('Id', $item->id);
        $this->availability($xml, $item);
        $xml->startElement('Prices');
        $xml->writeElement('Currency', $item->currency);
        $xml->writeElement('Price', $item->price);

        if ($item->discountedPrice !== null) {
            $xml->writeElement('DiscountedPrice', $item->discountedPrice);
        }

        $xml->endElement();
        $xml->endElement();
    }

    private function availability(XMLWriter $xml, PepitaItem $item): void
    {
        $xml->startElement('Availability');
        $xml->writeElement('Available', $item->available ? 'true' : 'false');
        $xml->writeElement('Quantity', $item->quantity);

        if ($item->shippingDelayDays !== null) {
            $xml->writeElement('ShippingDelay', (string) $item->shippingDelayDays);
        }

        $xml->endElement();
    }
}
