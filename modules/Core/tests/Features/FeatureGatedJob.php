<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Features;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\RequiresFeature;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class FeatureGatedJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public static int $runs = 0;

    public function __construct(public ?FeatureContext $context = null) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RequiresFeature('core.background', $this->context)];
    }

    public function handle(): void
    {
        self::$runs++;
    }
}
