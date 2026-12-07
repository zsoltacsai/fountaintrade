<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Settings;

use FountainTrade\Pos\Models\PosSetting;

final readonly class PosSettings
{
    public const string SALE_SOUND = 'pos.sale_sound.enabled';

    public const string MANUAL_LINE_REQUIRES_APPROVAL = 'pos.manual_line.requires_approval';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [self::SALE_SOUND, self::MANUAL_LINE_REQUIRES_APPROVAL];
    }

    public function enabled(string $key): bool
    {
        if (! in_array($key, self::keys(), true)) {
            return false;
        }

        $value = PosSetting::query()->where('key', $key)->value('value');

        return $value === '1';
    }

    public function set(string $key, bool $value): void
    {
        if (! in_array($key, self::keys(), true)) {
            return;
        }

        PosSetting::query()->updateOrCreate(['key' => $key], ['value' => $value ? '1' : '0']);
    }

    /**
     * @return array<string, bool>
     */
    public function all(): array
    {
        $stored = PosSetting::query()->pluck('value', 'key')->all();
        $settings = [];

        foreach (self::keys() as $key) {
            $settings[$key] = ($stored[$key] ?? '0') === '1';
        }

        return $settings;
    }
}
