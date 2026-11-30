<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Tests\Fixtures;

use FountainTrade\Catalog\Models\ProductVariant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class ProductVariantCountJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @var list<int> */
    public static array $counts = [];

    public static function reset(): void
    {
        self::$counts = [];
    }

    public function handle(): void
    {
        self::$counts[] = ProductVariant::query()->count();
    }
}
