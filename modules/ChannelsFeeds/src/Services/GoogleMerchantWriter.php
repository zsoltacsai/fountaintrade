<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\CatalogUnavailable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\Inventory\Contracts\StockLevelReader;
use XMLWriter;

final readonly class GoogleMerchantWriter
{
    public const int PAGE = 500;

    public const int MAX_PAGES = 200;

    public const string NAMESPACE = 'http://base.google.com/ns/1.0';

    public function __construct(
        private ProductCatalog $catalog,
        private StockLevelReader $stock,
        private FeedItemFactory $items,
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

        $rule = FeedSelectionRule::for($profile);
        $since = CarbonImmutable::createFromTimestamp(0);
        $afterId = null;

        try {
            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $products = $this->catalog->changedSince($since, $afterId, self::PAGE);
                $levels = $this->levels($products);

                foreach ($products as $product) {
                    if (! $rule->allows($product)) {
                        continue;
                    }

                    $item = $this->items->make($profile, $product, $levels[$product->id] ?? false);

                    if ($item !== null) {
                        $this->writeItem($xml, $item);
                    }
                }

                echo $xml->flush(true);
                $last = end($products);

                if (count($products) < self::PAGE || $last === false || $last->updatedAt === null) {
                    break;
                }

                $since = $last->updatedAt;
                $afterId = $last->id;
            }
        } catch (CatalogUnavailable) {
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        echo $xml->flush(true);
    }

    /**
     * @param  list<ProductData>  $products
     * @return array<int, bool>
     */
    private function levels(array $products): array
    {
        if ($products === []) {
            return [];
        }

        $totals = [];

        foreach ($this->stock->levelsFor(array_map(static fn (ProductData $product): int => $product->id, $products)) as $level) {
            $totals[$level->productId] = ($totals[$level->productId] ?? BigDecimal::zero())->plus(BigDecimal::of($level->quantity));
        }

        return array_map(static fn (BigDecimal $total): bool => $total->isPositive(), $totals);
    }

    private function writeItem(XMLWriter $xml, FeedItem $item): void
    {
        $xml->startElement('item');
        $xml->writeElement('g:id', $item->id);
        $xml->writeElement('title', $item->title);
        $xml->writeElement('description', $item->description);
        $xml->writeElement('link', $item->link);
        $xml->writeElement('g:image_link', $item->imageLink);
        $xml->writeElement('g:availability', $item->inStock ? 'in_stock' : 'out_of_stock');
        $xml->writeElement('g:condition', 'new');
        $xml->writeElement('g:price', $item->price);

        if ($item->gtin !== null) {
            $xml->writeElement('g:gtin', $item->gtin);
        } else {
            $xml->writeElement('g:identifier_exists', 'no');
        }

        $xml->endElement();
    }
}
