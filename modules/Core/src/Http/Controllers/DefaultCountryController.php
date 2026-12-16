<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Countries\CountryData;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Http\Requests\UpdateDefaultCountryRequest;
use FountainTrade\Core\Tenancy\DefaultCountrySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class DefaultCountryController
{
    use ChoosesResponseFormat;

    public function __construct(
        private DefaultCountrySettings $settings,
        private CountryRepository $countries,
        private TenantPermissions $permissions,
    ) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        $current = $this->settings->current();

        if ($this->wantsJson($request)) {
            return response()->json($current);
        }

        $actor = $request->user();
        $hungarian = app()->getLocale() === 'hu';

        return Inertia::render('core/DefaultCountry', [
            'setting' => $current,
            'countries' => array_map(
                static fn (CountryData $country): array => [
                    'value' => $country->code,
                    'label' => $hungarian ? $country->nameHu : $country->nameEn,
                ],
                $this->countries->all(),
            ),
            'canManage' => $actor instanceof User && $this->permissions->allows($actor, DefaultCountrySettings::MANAGE_PERMISSION),
        ]);
    }

    public function update(UpdateDefaultCountryRequest $request): JsonResponse|RedirectResponse
    {
        /** @var array{default_country: string|null} $validated */
        $validated = $request->validated();
        $actor = $request->user();

        $current = $this->settings->update($validated['default_country'], $actor instanceof User ? $actor->id : null);

        if ($this->wantsJson($request)) {
            return response()->json($current);
        }

        $this->toast('success', __('core::default-country.saved'));

        return back();
    }
}
