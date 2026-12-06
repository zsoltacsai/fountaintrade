<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Coupons;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\PlatformSettingChanged;
use FountainTrade\Billing\Models\PlatformSetting;
use Illuminate\Contracts\Events\Dispatcher;

final readonly class FriendRegistrationSwitch
{
    public const string KEY = 'friend_registration_enabled';

    public function __construct(private Dispatcher $events) {}

    public function enabled(): bool
    {
        return PlatformSetting::query()->where('key', self::KEY)->first()?->value === true;
    }

    public function set(bool $enabled, int $actorId, string $reason): void
    {
        PlatformSetting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => $enabled, 'updated_by' => $actorId],
        );

        $this->events->dispatch(new PlatformSettingChanged(self::KEY, $enabled, $actorId, $reason, CarbonImmutable::now()));
    }
}
