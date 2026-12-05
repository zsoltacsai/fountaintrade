<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Events\TenantProfileUpdated;
use FountainTrade\Core\Models\TenantProfile;
use Illuminate\Contracts\Events\Dispatcher;

final readonly class TenantProfileService
{
    public const array EDITABLE_FIELDS = [
        'short_name',
        'contact_name',
        'contact_email',
        'contact_phone',
        'invoice_notification_email',
        'default_payment_method',
        'default_payment_terms_days',
        'timezone',
    ];

    public function __construct(
        private TenantContext $tenantContext,
        private Dispatcher $events,
    ) {}

    public function current(): ?TenantProfile
    {
        $this->currentTenantId();

        return TenantProfile::query()->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $actor, array $attributes): ?TenantProfile
    {
        $tenantId = $this->currentTenantId();
        $profile = TenantProfile::query()->first();

        if (! $profile instanceof TenantProfile) {
            return null;
        }

        $previousTimezone = $profile->timezone;
        $changed = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }

            $value = $attributes[$field];

            if ($value instanceof PaymentMethod) {
                $value = $value->value;
            }

            if (self::comparable($profile->getAttribute($field)) !== self::comparable($value)) {
                $profile->setAttribute($field, $value);
                $changed[] = $field;
            }
        }

        if ($changed === []) {
            return $profile;
        }

        $profile->save();

        $this->events->dispatch(new TenantProfileUpdated(
            tenantId: $tenantId,
            actorId: $actor->id,
            changedFields: $changed,
            previousTimezone: in_array('timezone', $changed, true) ? $previousTimezone : null,
            timezone: in_array('timezone', $changed, true) ? $profile->timezone : null,
            occurredAt: CarbonImmutable::now(),
        ));

        return $profile;
    }

    private static function comparable(mixed $value): string
    {
        if ($value instanceof PaymentMethod) {
            return $value->value;
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private function currentTenantId(): int
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId) || ! $this->tenantContext->exists($tenantId)) {
            throw MissingTenantContext::forModel(TenantProfile::class);
        }

        return (int) $tenantId;
    }
}
