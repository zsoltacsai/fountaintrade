<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Customers;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerInputNormalizer;
use FountainTrade\Customers\Services\LikePattern;

final readonly class EloquentCustomerDirectory implements CustomerDirectory
{
    public function __construct(
        private PersonalDataAccessLog $accessLog,
        private Entitlements $entitlements,
    ) {}

    public function find(int|string $id): ?CustomerData
    {
        if (is_string($id) && preg_match('/^[0-9]+$/', $id) !== 1) {
            return null;
        }

        $customer = Customer::query()->whereNull('anonymized_at')->find($id);

        if (! $customer instanceof Customer) {
            return null;
        }

        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Viewed,
            subjectType: 'customers_customer',
            subjectId: $customer->id,
            count: 1,
            purpose: 'customer_lookup',
            fields: ['identity', 'contact', 'address', 'tax_id'],
        ));

        return $customer->toData();
    }

    public function search(string $term, int $limit = 20): array
    {
        $term = trim($term);

        if ($term === '' || ! $this->entitlements->hasModule('customers')) {
            return [];
        }

        $limit = max(1, min($limit, 100));
        $pattern = LikePattern::contains($term);
        $taxKey = CustomerInputNormalizer::taxNumberKey($term);
        $taxPattern = $taxKey === null || mb_strlen($taxKey) < 3 ? null : LikePattern::contains($taxKey);

        /** @var list<CustomerData> $customers */
        $customers = Customer::query()
            ->whereNull('anonymized_at')
            ->where(static function ($query) use ($pattern, $taxPattern): void {
                $query->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern);

                if ($taxPattern !== null) {
                    $query->orWhere('tax_number_key', 'like', $taxPattern)
                        ->orWhere('tax_number', 'like', $taxPattern);
                }
            })
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(static fn (Customer $customer): CustomerData => $customer->toData())
            ->values()
            ->all();

        if ($customers !== []) {
            $this->accessLog->record(new PersonalDataAccess(
                kind: PersonalDataAccessKind::Listed,
                subjectType: 'customers_customer',
                subjectId: null,
                count: count($customers),
                purpose: 'customer_lookup',
                fields: ['identity', 'contact', 'address', 'tax_id'],
                filtered: true,
            ));
        }

        return $customers;
    }
}
