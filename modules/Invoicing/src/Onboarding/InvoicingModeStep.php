<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

final readonly class InvoicingModeStep implements OnboardingStep
{
    public const string KEY = 'invoicing';

    public const string NONE = 'none';

    public const string EXTERNAL = 'external';

    public const string OWN = 'own';

    public function __construct(
        private InvoiceProviderSettingsDirectory $settings,
        private FeatureFlags $features,
        private LegacyProviderPolicy $legacyProviders,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function order(): int
    {
        return 40;
    }

    public function title(): string
    {
        return __('invoicing::onboarding.mode.title');
    }

    public function description(): string
    {
        return __('invoicing::onboarding.mode.description');
    }

    public function permission(): string
    {
        return 'invoicing.invoices.manage';
    }

    public function module(): ?string
    {
        return 'invoicing';
    }

    public function feature(): ?string
    {
        return null;
    }

    public function settingsRoute(): string
    {
        return 'invoicing.index';
    }

    public function isRelevant(): bool
    {
        return $this->settings->currentProviderCode() === null;
    }

    public function current(): array
    {
        return ['active_provider' => $this->settings->currentProviderCode()];
    }

    public function options(): array
    {
        return ['modes' => $this->modes()];
    }

    public function rules(): array
    {
        return [
            'mode' => [
                'required',
                'string',
                Rule::in(array_map(static fn (array $mode): string => $mode['value'], $this->modes())),
            ],
        ];
    }

    public function apply(User $actor, array $input): void {}

    /**
     * @return list<array{value: string, url: string|null}>
     */
    private function modes(): array
    {
        $modes = [['value' => self::NONE, 'url' => null]];
        $external = $this->externalUrl();
        $own = $this->ownUrl();

        if ($external !== null) {
            $modes[] = ['value' => self::EXTERNAL, 'url' => $external];
        }

        if ($own !== null) {
            $modes[] = ['value' => self::OWN, 'url' => $own];
        }

        return $modes;
    }

    private function ownUrl(): ?string
    {
        return $this->features->active('invoicing-own.provider') && Route::has('invoicing.own.show')
            ? route('invoicing.own.show')
            : null;
    }

    private function externalUrl(): ?string
    {
        return $this->features->active('invoicing-billingo.provider')
            && $this->legacyProviders->selectable('billingo')
            && Route::has('invoicing.billingo.settings')
            ? route('invoicing.billingo.settings')
            : null;
    }
}
