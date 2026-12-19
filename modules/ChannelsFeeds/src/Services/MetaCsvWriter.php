<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\Models\FeedProfile;

final readonly class MetaCsvWriter
{
    public const array COLUMNS = ['id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand', 'gtin', 'sale_price', 'sale_price_effective_date'];

    public function __construct(private FeedItemStream $stream) {}

    public function write(FeedProfile $profile): void
    {
        echo "\xEF\xBB\xBF".$this->line(self::COLUMNS);

        $buffer = '';

        foreach ($this->stream->items($profile) as $item) {
            if ($item === null) {
                echo $buffer;
                $buffer = '';
                flush();

                continue;
            }

            $buffer .= $this->line([
                $item->id,
                $item->title,
                $item->description,
                $item->inStock ? 'in stock' : 'out of stock',
                'new',
                $item->price,
                $item->link,
                $item->imageLink,
                $item->brand ?? '',
                $item->gtin ?? '',
                $item->salePrice ?? '',
                $item->saleWindow ?? '',
            ]);
        }

        echo $buffer;
    }

    /**
     * @param  list<string>  $fields
     */
    private function line(array $fields): string
    {
        return implode(',', array_map(static fn (string $field): string => '"'.str_replace('"', '""', $field).'"', $fields))."\r\n";
    }
}
