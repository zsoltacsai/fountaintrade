<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use XMLWriter;

final readonly class GoogleMerchantWriter
{
    public const string NAMESPACE = 'http://base.google.com/ns/1.0';

    public function __construct(
        private FeedItemStream $stream,
    ) {}

    public function write(FeedProfile $profile): void
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', self::NAMESPACE);
        $xml->startElement('channel');
        $xml->writeElement('title', FeedText::clean($profile->name, FeedProfiles::NAME_LIMIT) ?: 'Feed');
        $xml->writeElement('link', rtrim((string) config('app.url'), '/'));
        $xml->writeElement('description', $profile->locale === 'hu' ? 'Termékfeed' : 'Product feed');
        $xml->writeElement('language', $profile->locale);
        echo $xml->flush(true);

        foreach ($this->stream->items($profile) as $item) {
            if ($item === null) {
                echo $xml->flush(true);
            } else {
                $this->writeItem($xml, $item);
            }
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        echo $xml->flush(true);
    }

    private function writeItem(XMLWriter $xml, FeedItem $item): void
    {
        $xml->startElement('item');
        $xml->writeElement('g:id', $item->id);
        $xml->writeElement('title', $item->title);
        $xml->writeElement('description', $item->description);
        $xml->writeElement('link', $item->link);
        $xml->writeElement('g:image_link', $item->imageLink);
        foreach ($item->additionalImages as $image) {
            $xml->writeElement('g:additional_image_link', $image);
        }

        $xml->writeElement('g:availability', $item->inStock ? 'in_stock' : 'out_of_stock');
        if ($item->brand !== null) {
            $xml->writeElement('g:brand', $item->brand);
        }

        if ($item->productType !== null) {
            $xml->writeElement('g:product_type', $item->productType);
        }

        $xml->writeElement('g:condition', 'new');
        $xml->writeElement('g:price', $item->price);

        if ($item->salePrice !== null) {
            $xml->writeElement('g:sale_price', $item->salePrice);

            if ($item->saleWindow !== null) {
                $xml->writeElement('g:sale_price_effective_date', $item->saleWindow);
            }
        }

        if ($item->gtin !== null) {
            $xml->writeElement('g:gtin', $item->gtin);
        } else {
            $xml->writeElement('g:identifier_exists', 'no');
        }

        $xml->endElement();
    }
}
