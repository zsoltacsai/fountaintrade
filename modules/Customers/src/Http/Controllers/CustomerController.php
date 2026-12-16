<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Exceptions\CustomerAnonymized;
use FountainTrade\Customers\Exceptions\CustomerChangedMeanwhile;
use FountainTrade\Customers\Exceptions\CustomerReferenced;
use FountainTrade\Customers\Exceptions\TaxNumberAlreadyUsed;
use FountainTrade\Customers\Http\Requests\StoreCustomerRequest;
use FountainTrade\Customers\Http\Requests\UpdateCustomerRequest;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerDeletion;
use FountainTrade\Customers\Services\CustomerWriter;
use FountainTrade\Customers\Services\LikePattern;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class CustomerController
{
    public const int DEFAULT_PER_PAGE = 50;

    public const int MAX_PER_PAGE = 100;

    public function index(Request $request, CountryRepository $countries, PersonalDataAccessLog $accessLog): InertiaResponse|JsonResponse|RedirectResponse
    {
        Gate::authorize('customers.view');

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $query = Customer::query()->orderBy('name')->orderBy('id');

        if ($search !== '') {
            $pattern = LikePattern::contains($search);

            $query->where(static function ($builder) use ($pattern): void {
                $builder->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)
                    ->orWhere('phone', 'like', $pattern)
                    ->orWhere('city', 'like', $pattern);
            });
        }

        $perPage = $this->perPage($request);
        $page = $query->paginate($perPage);

        if ($page->currentPage() > $page->lastPage()) {
            $request->session()->reflash();

            return $this->pageRedirect($request, $page->lastPage());
        }

        $countryNames = $this->countryNames($countries);
        $customers = $page->getCollection()
            ->map(static fn (Customer $customer): array => self::serialize($customer, $countryNames))
            ->values()
            ->all();

        if ($customers !== []) {
            $accessLog->record(new PersonalDataAccess(
                kind: PersonalDataAccessKind::Listed,
                subjectType: 'customers_customer',
                subjectId: null,
                count: count($customers),
                purpose: 'customer_management',
                fields: ['identity', 'contact', 'address', 'tax_id'],
                filtered: $search !== '',
            ));
        }

        $data = [
            'customers' => $customers,
            'types' => self::typeOptions(),
            'countries' => $this->countryOptions($countries),
            'search' => $search,
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($data);
        }

        return Inertia::render('customers/Index', [
            ...$data,
            'canManage' => Gate::allows('customers.manage'),
        ]);
    }

    public function store(StoreCustomerRequest $request, CustomerWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('customers.manage');

        try {
            $customer = $writer->create($this->attributes($request), $this->actorId($request));
        } catch (TaxNumberAlreadyUsed) {
            return $this->taxNumberTaken($request);
        }

        $duplicateTaxNumber = $this->hasDuplicateTaxNumber($customer);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'customer' => self::serialize($customer, $this->countryNames(app(CountryRepository::class))),
                'warnings' => $duplicateTaxNumber ? ['duplicate_tax_number'] : [],
            ], 201);
        }

        $this->flashSaved($customer, 'created', $duplicateTaxNumber);

        return $this->indexRedirect($request);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, CustomerWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('customers.manage');

        try {
            $customer = $writer->update(
                $customer,
                $this->attributes($request),
                $this->actorId($request),
                expectedUpdatedAt: $this->expectedUpdatedAt($request),
            );
        } catch (CustomerAnonymized) {
            return $this->conflict($request, 'anonymized');
        } catch (CustomerChangedMeanwhile) {
            return $this->conflict($request, 'changed_meanwhile');
        } catch (TaxNumberAlreadyUsed) {
            return $this->taxNumberTaken($request);
        }

        $duplicateTaxNumber = $this->hasDuplicateTaxNumber($customer);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'customer' => self::serialize($customer, $this->countryNames(app(CountryRepository::class))),
                'warnings' => $duplicateTaxNumber ? ['duplicate_tax_number'] : [],
            ]);
        }

        $this->flashSaved($customer, 'updated', $duplicateTaxNumber);

        return $this->indexRedirect($request);
    }

    public function destroy(Request $request, Customer $customer, CustomerDeletion $deletion): RedirectResponse|JsonResponse
    {
        Gate::authorize('customers.manage');

        $name = $customer->name;

        try {
            $deletion->delete($customer, $this->actorId($request));
        } catch (CustomerReferenced) {
            return $this->conflict($request, 'referenced');
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers::customers.deleted', ['name' => $name])]);

        return $this->indexRedirect($request);
    }

    private function hasDuplicateTaxNumber(Customer $customer): bool
    {
        $key = $customer->tax_number_key;

        if ($key === null || $key === '') {
            return false;
        }

        return Customer::query()->where('tax_number_key', $key)->whereKeyNot($customer->id)->exists();
    }

    private function flashSaved(Customer $customer, string $action, bool $duplicateTaxNumber): void
    {
        if ($duplicateTaxNumber) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('customers::customers.duplicate_tax_number')]);

            return;
        }

        $message = $action === 'created'
            ? __('customers::customers.created', ['name' => $customer->name])
            : __('customers::customers.updated', ['name' => $customer->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function perPage(Request $request): int
    {
        $value = $request->query('per_page');

        if (! is_string($value) || ! ctype_digit($value)) {
            return self::DEFAULT_PER_PAGE;
        }

        return max(1, min((int) $value, self::MAX_PER_PAGE));
    }

    private function pageRedirect(Request $request, int $page): RedirectResponse
    {
        return redirect()->route('customers.index', array_filter([
            'q' => $this->searchQuery($request),
            'per_page' => $request->query('per_page'),
            'page' => $page > 1 ? $page : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));
    }

    private function searchQuery(Request $request): ?string
    {
        $search = $request->query('q');

        return is_string($search) && trim($search) !== '' ? $search : null;
    }

    private function conflict(Request $request, string $reason): RedirectResponse|JsonResponse
    {
        $message = match ($reason) {
            'referenced' => __('customers::customers.conflicts.referenced'),
            'anonymized' => __('customers::customers.conflicts.anonymized'),
            default => __('customers::customers.conflicts.changed_meanwhile'),
        };

        if ($request->wantsJson() && ! $request->inertia()) {
            $payload = ['message' => $message, 'reason' => $reason];

            if ($reason === 'referenced' && Route::has('core.privacy-requests.index')) {
                $payload['privacy_requests_url'] = route('core.privacy-requests.index');
            }

            return response()->json($payload, 409);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return $this->indexRedirect($request);
    }

    private function taxNumberTaken(Request $request): RedirectResponse|JsonResponse
    {
        $message = __('customers::customers.validation.tax_number_taken');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'message' => $message,
                'reason' => 'duplicate_tax_number',
                'errors' => ['tax_number' => [$message]],
            ], 409);
        }

        return back()->withErrors(['tax_number' => $message]);
    }

    private function expectedUpdatedAt(Request $request): ?Carbon
    {
        $value = $request->input('updated_at');

        return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
    }

    /**
     * @param  array<string, string>  $countryNames
     * @return array{id: int, name: string, type: string, type_label: string, email: string|null, phone: string|null, tax_number: string|null, country_code: string|null, country_name: string|null, postal_code: string|null, city: string|null, address_line: string|null, notes: string|null, active: bool, anonymized: bool, updated_at: string|null}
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
            'anonymized' => $customer->isAnonymized(),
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

    /**
     * @return array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}
     */
    private function attributes(FormRequest $request): array
    {
        /** @var array{name: string, type: string, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        return [...$validated, 'type' => CustomerType::from($validated['type'])];
    }

    private function indexRedirect(Request $request): RedirectResponse
    {
        return $this->pageRedirect($request, $this->pageOf($request));
    }

    private function pageOf(Request $request): int
    {
        $page = $request->query('page');

        return is_string($page) && ctype_digit($page) ? max(1, (int) $page) : 1;
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
