<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Pos\Http\Requests\SearchCustomersRequest;
use FountainTrade\Pos\Sales\CustomerLookup;
use Illuminate\Http\JsonResponse;

final readonly class CustomerLookupController
{
    public function __construct(private CustomerLookup $lookup) {}

    public function search(SearchCustomersRequest $request): JsonResponse
    {
        $found = $this->lookup->search((string) $request->string('q'));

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
