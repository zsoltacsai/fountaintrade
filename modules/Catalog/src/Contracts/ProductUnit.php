<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

enum ProductUnit: string
{
    case Piece = 'pcs';
    case Pair = 'pair';
    case Pack = 'pack';
    case Box = 'box';
    case Set = 'set';
    case Meter = 'm';
    case SquareMeter = 'm2';
    case Kilogram = 'kg';
    case Gram = 'g';
    case Liter = 'l';
    case Milliliter = 'ml';

    public const int MAX_LENGTH = 16;

    public function label(): string
    {
        return match ($this) {
            self::Piece => __('catalog::products.units.pcs'),
            self::Pair => __('catalog::products.units.pair'),
            self::Pack => __('catalog::products.units.pack'),
            self::Box => __('catalog::products.units.box'),
            self::Set => __('catalog::products.units.set'),
            self::Meter => __('catalog::products.units.m'),
            self::SquareMeter => __('catalog::products.units.m2'),
            self::Kilogram => __('catalog::products.units.kg'),
            self::Gram => __('catalog::products.units.g'),
            self::Liter => __('catalog::products.units.l'),
            self::Milliliter => __('catalog::products.units.ml'),
        };
    }

    /**
     * @return list<string>
     */
    public function aliases(): array
    {
        return match ($this) {
            self::Piece => ['pcs', 'pc', 'piece', 'pieces', 'db', 'darab', 'szt'],
            self::Pair => ['pair', 'pairs', 'par'],
            self::Pack => ['pack', 'package', 'pkg', 'csomag', 'csom'],
            self::Box => ['box', 'doboz', 'dob'],
            self::Set => ['set', 'szett', 'keszlet'],
            self::Meter => ['m', 'meter', 'metre', 'meterek'],
            self::SquareMeter => ['m2', 'nm', 'negyzetmeter', 'sqm'],
            self::Kilogram => ['kg', 'kilo', 'kilogram', 'kilogramm'],
            self::Gram => ['g', 'gr', 'gram', 'gramm'],
            self::Liter => ['l', 'lit', 'liter', 'litre'],
            self::Milliliter => ['ml', 'milliliter'],
        };
    }

    public static function fromText(string $text): ?self
    {
        $key = self::key($text);

        foreach (self::cases() as $unit) {
            if (in_array($key, $unit->aliases(), true)) {
                return $unit;
            }
        }

        return null;
    }

    public static function normalize(string $text): ?string
    {
        $trimmed = trim($text);

        if ($trimmed === '') {
            return null;
        }

        return self::fromText($trimmed)->value ?? mb_strtolower($trimmed);
    }

    private static function key(string $text): string
    {
        $decomposed = \Normalizer::normalize(mb_strtolower(trim($text)), \Normalizer::FORM_D);
        $stripped = is_string($decomposed) ? preg_replace('/\p{Mn}+/u', '', $decomposed) : null;
        $base = is_string($stripped) ? $stripped : mb_strtolower(trim($text));

        return str_replace(['²', '.', ' '], ['2', '', ''], $base);
    }
}
