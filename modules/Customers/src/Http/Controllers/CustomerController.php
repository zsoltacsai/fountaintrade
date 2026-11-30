<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Http\Requests\StoreCustomerRequest;
use FountainTrade\Customers\Http\Requests\UpdateCustomerRequest;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class CustomerController
{
    public function index(Request $request, CountryRepository $countries): InertiaResponse|JsonResponse
    {
        Gate::authorize('customers.view');

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $query = Customer::query()->orderBy('name')->orderBy('id');

        if ($search !== '') {
            $pattern = '%'.$search.'%';

            $query->where(static function ($builder) use ($pattern): void {
                $builder->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern)
                    ->orWhere('city', 'like', $pattern);
            });
        }

        $countryNames = $this->countryNames($countries);
        $customers = $query->get()
            ->map(static fn (Customer $customer): array => self::serialize($customer, $countryNames))
            ->values()
            ->all();

        $data = [
            'customers' => $customers,
            'types' => self::typeOptions(),
            'countries' => $this->countryOptions($countries),
            'search' => $search,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($data);
        }

        return Inertia::render('customers/Index', [
            ...$data,
            'canManage' => Gate::allows('customers.manage'),
        ]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('customers.manage');

        /** @var array{name: string, type: string, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $customer = Customer::query()->create([
            'name' => $validated['name'],
            'type' => CustomerType::from($validated['type']),
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'tax_number' => $validated['tax_number'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'city' => $validated['city'] ?? null,
            'address_line' => $validated['address_line'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        event(new CustomerCreated(
            tenantId: $this->tenantId(),
            customerId: $customer->id,
            name: $customer->name,
            type: $customer->type,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'customer' => self::serialize($customer, $this->countryNames(app(CountryRepository::class))),
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers::customers.created', ['name' => $customer->name])]);

        return $this->indexRedirect($request);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse|JsonResponse
    {
        Gate::authorize('customers.manage');

        /** @var array{name: string, type: string, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $customer->fill([
            'name' => $validated['name'],
            'type' => CustomerType::from($validated['type']),
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'tax_number' => $validated['tax_number'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'city' => $validated['city'] ?? null,
            'address_line' => $validated['address_line'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        if (array_key_exists('active', $validated)) {
            $customer->active = $validated['active'];
        }

        $customer->save();

        event(new CustomerUpdated(
            tenantId: $this->tenantId(),
            customerId: $customer->id,
            name: $customer->name,
            type: $customer->type,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'customer' => self::serialize($customer, $this->countryNames(app(CountryRepository::class))),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers::customers.updated', ['name' => $customer->name])]);

        return $this->indexRedirect($request);
    }

    public function destroy(Request $request, Customer $customer, CustomerDeletion $deletion): RedirectResponse|JsonResponse
    {
        Gate::authorize('customers.manage');

        $name = $customer->name;

        $deletion->delete($customer, $this->actorId($request));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers::customers.deleted', ['name' => $name])]);

        return $this->indexRedirect($request);
    }

    /**
     * @param  array<string, string>  $countryNames
     * @return array{id: int, name: string, type: string, type_label: string, email: string|null, phone: string|null, tax_number: string|null, country_code: string|null, country_name: string|null, postal_code: string|null, city: string|null, address_line: string|null, notes: string|null, active: bool, updated_at: string|null}
     */
    private static function serialize(Customer $customer, array $countryNames): array
    {
        $countryCode = $customer->country_code;

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'type' => $customer->type->value,
            'type_label' => $customer->type->label(),
            'email' => $customer->email,
            'phone' => $customer->phone,
            'tax_number' => $customer->tax_number,
            'country_code' => $countryCode,
            'country_name' => $countryCode === null ? null : ($countryNames[$countryCode] ?? $countryCode),
            'postal_code' => $customer->postal_code,
            'city' => $customer->city,
            'address_line' => $customer->address_line,
            'notes' => $customer->notes,
            'active' => $customer->active,
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function typeOptions(): array
    {
        return array_map(
            static fn (CustomerType $type): array => ['value' => $type->value, 'label' => $type->label()],
            CustomerType::cases(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function countryNames(CountryRepository $countries): array
    {
        $names = [];

        foreach ($countries->all() as $country) {
            $names[$country->code] = app()->getLocale() === 'hu' ? $country->nameHu : $country->nameEn;
        }

        return $names;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function countryOptions(CountryRepository $countries): array
    {
        $locale = app()->getLocale();

        return array_map(
            static fn (CountryData $country): array => [
                'value' => $country->code,
                'label' => $locale === 'hu' ? $country->nameHu : $country->nameEn,
            ],
            $countries->all(),
        );
    }

    private function tenantId(): int
    {
        return (int) (app(TenantContext::class)->currentTenantId() ?? 0);
    }

    private function indexRedirect(Request $request): RedirectResponse
    {
        $search = $request->query('q');
        $filters = is_string($search) && trim($search) !== '' ? ['q' => $search] : [];

        return redirect()->route('customers.index', $filters);
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
