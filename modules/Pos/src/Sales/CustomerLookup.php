<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Customers\Contracts\CustomerDirectory;

final readonly class CustomerLookup
{
    public const int LIMIT = 8;

    public const int MIN_TERM_LENGTH = 2;

    public function __construct(
        private CustomerSearchGate $gate,
        private CustomerDirectory $customers,
    ) {}

    /**
     * @return list<CustomerData>
     */
    public function search(string $term): array
    {
        $this->gate->authorize();

        $term = trim($term);

        if (mb_strlen($term) < self::MIN_TERM_LENGTH) {
            return [];
        }

        return $this->customers->search($term, self::LIMIT);
    }
}
