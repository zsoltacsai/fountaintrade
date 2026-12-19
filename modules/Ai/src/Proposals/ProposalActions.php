<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

use FountainTrade\Ai\Proposals\Actions\StockAdjustment;
use Illuminate\Contracts\Container\Container;

final readonly class ProposalActions
{
    public function __construct(private Container $container) {}

    /**
     * @return list<class-string<ProposalAction>>
     */
    public static function all(): array
    {
        return [
            StockAdjustment::class,
        ];
    }

    public function find(string $type): ?ProposalAction
    {
        foreach (self::all() as $class) {
            if ($class::type() === $type) {
                return $this->container->make($class);
            }
        }

        return null;
    }
}
