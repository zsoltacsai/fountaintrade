<?php

declare(strict_types=1);

namespace FountainTrade\Core\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Http\Requests\UpdateTenantProfileRequest;
use FountainTrade\Core\Tenancy\TenantProfileService;
use Illuminate\Support\Arr;

final readonly class CompanyDetailsStep implements OnboardingStep
{
    public const string KEY = 'company';

    private const array FIELDS = [
        'short_name',
        'contact_name',
        'contact_email',
        'contact_phone',
        'invoice_notification_email',
        'default_payment_method',
        'default_payment_terms_days',
    ];

    public function __construct(private TenantProfileService $profiles) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function order(): int
    {
        return 10;
    }

    public function title(): string
    {
        return __('core::onboarding.steps.company.title');
    }

    public function description(): string
    {
        return __('core::onboarding.steps.company.description');
    }

    public function permission(): string
    {
        return OnboardingWizard::MANAGE_PERMISSION;
    }

    public function module(): ?string
    {
        return null;
    }

    public function feature(): ?string
    {
        return null;
    }

    public function settingsRoute(): ?string
    {
        return 'core.tenant-settings.show';
    }

    public function isRelevant(): bool
    {
        return $this->profiles->current() !== null;
    }

    public function current(): array
    {
        $profile = $this->profiles->current();

        if ($profile === null) {
            return [];
        }

        return [
            'legal_name' => $profile->legal_name,
            'tax_number' => $profile->tax_number,
            'short_name' => $profile->short_name,
            'contact_name' => $profile->contact_name,
            'contact_email' => $profile->contact_email,
            'contact_phone' => $profile->contact_phone,
            'invoice_notification_email' => $profile->invoice_notification_email,
            'default_payment_method' => $profile->default_payment_method->value,
            'default_payment_terms_days' => $profile->default_payment_terms_days,
        ];
    }

    public function options(): array
    {
        return [
            'payment_methods' => array_map(static fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases()),
        ];
    }

    public function rules(): array
    {
        return array_map(
            static fn (mixed $rules): array => ['sometimes', ...(array) $rules],
            Arr::only((new UpdateTenantProfileRequest)->rules(), self::FIELDS),
        );
    }

    public function apply(User $actor, array $input): void
    {
        $this->profiles->update($actor, Arr::only($input, self::FIELDS));
    }
}
