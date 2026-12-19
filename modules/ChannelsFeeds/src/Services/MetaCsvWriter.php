<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\Models\FeedProfile;

final readonly class MetaCsvWriter
{
    public const array COLUMNS = ['id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand', 'gtin'];

    public function __construct(private FeedItemStream $stream) {}

    public function write(FeedProfile $profile): void
    {
        echo "\xEF\xBB\xBF".$this->line(self::COLUMNS);

        $brand = FeedText::clean((string) $profile->default_brand, 100);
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
                $brand,
                $item->gtin ?? '',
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
