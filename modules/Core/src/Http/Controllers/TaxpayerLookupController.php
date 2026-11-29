<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookup;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookupStatus;
use FountainTrade\Core\Http\Requests\TaxpayerLookupRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class TaxpayerLookupController
{
    public function __construct(private TaxpayerLookup $lookup) {}

    public function __invoke(TaxpayerLookupRequest $request): JsonResponse
    {
        /** @var array{tax_number: string} $validated */
        $validated = $request->validated();

        $result = $this->lookup->lookup($validated['tax_number']);

        $statusCode = match ($result->status) {
            TaxpayerLookupStatus::Found => Response::HTTP_OK,
            TaxpayerLookupStatus::NotFound => Response::HTTP_NOT_FOUND,
            TaxpayerLookupStatus::NotConfigured, TaxpayerLookupStatus::Unavailable => Response::HTTP_SERVICE_UNAVAILABLE,
        };

        return response()->json($result->toArray(), $statusCode);
    }
}
