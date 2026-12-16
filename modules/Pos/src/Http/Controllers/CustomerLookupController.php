<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Pos\Http\Requests\SearchCustomersRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class CustomerLookupController
{
    public const string FLAG = 'pos.customer-search';

    public const int LIMIT = 8;

    public function __construct(private CustomerDirectory $customers) {}

    public function search(SearchCustomersRequest $request): JsonResponse
    {
        Gate::authorize('pos.sales.sell');

        $found = $this->customers->search((string) $request->string('q'), self::LIMIT);

        return response()->json([
            'customers' => array_map(
                static fn (CustomerData $customer): array => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'tax_number' => $customer->taxNumber,
                ],
                $found,
            ),
        ]);
    }
}
